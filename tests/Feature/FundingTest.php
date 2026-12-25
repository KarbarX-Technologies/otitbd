<?php

use App\Enums\FundingStage;
use App\Models\Memorial;
use App\Models\User;
use App\Notifications\FundingRunsOut;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\artisan;
use function Pest\Laravel\get;
use function Pest\Laravel\travelTo;

/** A page paid for until 2030, whose owner has a confirmed email. */
function fundedPage(): Memorial
{
    return Memorial::factory()->create(['funded_until' => 2030, 'owner_id' => User::factory()->create(['email' => 'owner@example.com', 'email_verified_at' => now()])->id]);
}

/** Run the daily command at this time in Bangladesh. */
function tellFundingOn(string $time): void
{
    travelTo(Carbon::parse($time, 'Asia/Dhaka'));
    artisan('otitbd:tell-funding')->assertSuccessful();
}

beforeEach(fn () => Notification::fake());

it('tells the owner once from 1 October, and once from 1 January, by the calendar of Bangladesh', function () {
    $owner = fundedPage()->owner;
    $sent = fn (FundingStage $stage): int => Notification::sent($owner, FundingRunsOut::class, fn (FundingRunsOut $mail): bool => $mail->stage === $stage)->count();

    tellFundingOn('2030-09-30 23:59');
    Notification::assertNothingSent();

    foreach (['2030-10-01 00:01', '2030-10-02 10:00', '2030-12-31 23:59'] as $time) {
        tellFundingOn($time);
        expect([$sent(FundingStage::Short), $sent(FundingStage::General)])->toBe([1, 0]);
    }
    foreach (['2031-01-01 00:01', '2031-10-01 10:00', '2032-01-01 10:00'] as $time) {
        tellFundingOn($time);
        expect([$sent(FundingStage::Short), $sent(FundingStage::General)])->toBe([1, 1]);
    }
});

it('starts again when a new year is paid for, and not when something else changes', function () {
    $page = fundedPage();
    tellFundingOn('2030-10-01 10:00');
    $page->refresh()->update(['story' => 'নতুন কথা']);
    tellFundingOn('2030-10-02 10:00');
    Notification::assertCount(1);

    $page->refresh()->update(['funded_until' => 2031]);
    tellFundingOn('2030-10-03 10:00');
    Notification::assertCount(1);
    tellFundingOn('2031-10-01 10:00');
    Notification::assertCount(2);
});

it('sends nothing without a year, an owner or a confirmed email', function () {
    fundedPage()->update(['funded_until' => null]);
    Memorial::factory()->create(['funded_until' => 2020]);
    Memorial::factory()->create(['funded_until' => 2020, 'owner_id' => User::factory()->create(['email' => 'new@example.com', 'email_verified_at' => null])->id]);
    tellFundingOn('2031-01-01 10:00');

    Notification::assertNothingSent();
});

it('writes the email with the name, the year in Bangla and where to give', function (FundingStage $stage) {
    $page = fundedPage();
    $mail = (new FundingRunsOut($page, $stage))->toMail($page->owner ?? throw new RuntimeException('no owner'));

    expect(implode(' ', $mail->introLines))->toContain($page->name_bn, '২০৩০', __('memorial.funding_mail.stays'))
        ->and($mail->subject)->toContain($page->name_bn)
        ->and($mail->actionUrl)->toBe(route('contribute', ['m' => $page]));
})->with(FundingStage::cases());

it('says on the page that the general fund pays once the year is over', function () {
    $page = fundedPage();
    travelTo(Carbon::parse('2030-11-01', 'Asia/Dhaka'));
    get(route('memorials.show', $page))->assertSee('২০৩০ সাল পর্যন্ত মেটানো আছে')->assertDontSee(__('memorial.funded_general'));
    travelTo(Carbon::parse('2031-01-01', 'Asia/Dhaka'));
    get(route('memorials.show', $page))->assertSee(__('memorial.funded_general'))->assertDontSee('সাল পর্যন্ত মেটানো');
});

it('says it on the owner\'s own list, also without an email', function () {
    $owner = User::factory()->create(['email' => null, 'email_verified_at' => null]);
    Memorial::factory()->create(['funded_until' => 2030, 'owner_id' => $owner->id]);
    actingAs($owner);

    foreach (['2030-09-30' => null, '2030-10-01' => 'এই পাতার খরচ ২০৩০ সালের শেষ পর্যন্ত', '2031-01-01' => __('memorial.funding_owner.general')] as $day => $words) {
        travelTo(Carbon::parse($day, 'Asia/Dhaka'));
        $words === null
            ? get(route('my.memorials'))->assertOk()->assertDontSee('এই পাতার খরচ')
            : get(route('my.memorials'))->assertOk()->assertSee($words);
    }
});
