<?php

use App\Actions\ApproveDeathReport;
use App\Enums\DatePrecision;
use App\Enums\DeathReportStatus;
use App\Enums\Visibility;
use App\Livewire\Admin\DeathReportQueue;
use App\Livewire\HeirPages;
use App\Models\DeathReport;
use App\Models\Memorial;
use App\Models\MemorialHeir;
use App\Models\User;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

/** Someone's own page, made while alive, naming the given phones as heirs. */
function ownPageNaming(string ...$phones): Memorial
{
    $subject = User::factory()->create(['phone' => '+8801'.fake()->unique()->numerify('6########'), 'phone_verified_at' => now()]);
    $memorial = Memorial::factory()->living()->familyOnly()->create([
        'name_bn' => 'নিজাম উদ্দিন',
        'owner_id' => $subject->id,
        'subject_user_id' => $subject->id,
        'birth_date' => '1950-01-01',
    ]);
    foreach ($phones as $phone) {
        MemorialHeir::factory()->for($memorial)->create(['phone' => $phone, 'note' => 'বড় ছেলে']);
    }

    return $memorial;
}

function heir(string $phone = '+8801812345678', bool $verified = true): User
{
    return User::factory()->create(['phone' => $phone, 'phone_verified_at' => $verified ? now() : null]);
}

function admin_user(): User
{
    return User::factory()->create(['is_admin' => true]);
}

describe('the heir', function () {
    it('sees only the pages that named their confirmed number, on my pages and /my/heir', function () {
        ownPageNaming('+8801812345678');
        Memorial::factory()->living()->familyOnly()->create(['name_bn' => 'অন্য কেউ', 'subject_user_id' => User::factory()->create()->id]);
        actingAs(heir());

        get(route('my.memorials'))->assertOk()->assertSee(__('heirs.report.named_box'))->assertSee('নিজাম উদ্দিন')->assertDontSee('অন্য কেউ');
        get(route('my.heir'))->assertOk()->assertSee('নিজাম উদ্দিন')->assertDontSee('অন্য কেউ');
    });

    it('sees nothing with an unconfirmed number', function () {
        ownPageNaming('+8801812345678');
        actingAs(heir(verified: false));

        get(route('my.memorials'))->assertDontSee(__('heirs.report.named_box'));
        get(route('my.heir'))->assertSee(__('heirs.report.none'))->assertDontSee('নিজাম উদ্দিন');
    });

    it('reports the death; nothing on the page changes yet', function () {
        $memorial = ownPageNaming('+8801812345678');
        $heir = heir();
        actingAs($heir);

        Livewire::test(HeirPages::class)
            ->call('open', $memorial->id)
            ->set('deathPrecision', 'day')->set('deathValue', '2026-12-01')->set('note', 'বাড়িতে মারা গেছেন')
            ->call('submit')->assertHasNoErrors()
            ->assertSee(__('heirs.report.waiting'));

        $report = DeathReport::sole();
        expect($report->only(['memorial_id', 'reporter_id', 'note']))->toBe(['memorial_id' => $memorial->id, 'reporter_id' => $heir->id, 'note' => 'বাড়িতে মারা গেছেন'])
            ->and($report->status)->toBe(DeathReportStatus::Pending)
            ->and($report->death_date->format('Y-m-d'))->toBe('2026-12-01');
        expect($memorial->fresh()?->is_living)->toBeTrue();
    });

    it('still cannot open the page before an admin approves', function () {
        $memorial = ownPageNaming('+8801812345678');
        DeathReport::factory()->for($memorial)->create(['reporter_id' => ($heir = heir())->id]);
        actingAs($heir);

        get(route('memorials.show', $memorial))->assertNotFound();
        get(route('memorials.edit', $memorial))->assertNotFound();
    });

    it('needs a real date, not before the birth', function (string $precision, string $value) {
        $memorial = ownPageNaming('+8801812345678');
        actingAs(heir());

        Livewire::test(HeirPages::class)->call('open', $memorial->id)
            ->set('deathPrecision', $precision)->set('deathValue', $value)
            ->call('submit')->assertHasErrors('deathValue');

        expect(DeathReport::query()->count())->toBe(0);
    })->with([['day', ''], ['day', '2026-02-30'], ['year', '1940'], ['day', '2999-01-01']]);

    it('allows one waiting report per page', function () {
        $memorial = ownPageNaming('+8801812345678', '+8801912345678');
        DeathReport::factory()->for($memorial)->create();
        actingAs(heir('+8801912345678'));

        Livewire::test(HeirPages::class)->call('open', $memorial->id)
            ->set('deathPrecision', 'year')->set('deathValue', '২০২৬')
            ->call('submit')->assertHasErrors('deathValue');

        expect(DeathReport::query()->count())->toBe(1);
    });

    it('lets the owner report from their own account', function () {
        $memorial = ownPageNaming();
        actingAs($memorial->owner()->sole());

        Livewire::test(HeirPages::class)->call('open', $memorial->id)
            ->set('deathPrecision', 'year')->set('deathValue', '2026')
            ->call('submit')->assertHasNoErrors();

        expect(DeathReport::sole()->death_precision)->toBe(DatePrecision::Year);
    });

    it('refuses anyone else, and pages that are not an own page while alive', function (string $case) {
        $heir = heir();
        $memorial = match ($case) {
            'not named' => ownPageNaming('+8801912345678'),
            'unconfirmed phone' => ownPageNaming('+8801812345678'),
            'ordinary living page' => tap(Memorial::factory()->living()->familyOnly()->create(), fn (Memorial $m) => MemorialHeir::factory()->for($m)->create(['phone' => $heir->phone])),
            'already a memorial' => tap(ownPageNaming('+8801812345678'), fn (Memorial $m) => $m->update(['is_living' => false])),
            default => throw new InvalidArgumentException("Unknown case: $case"),
        };
        if ($case === 'unconfirmed phone') {
            $heir->forceFill(['phone_verified_at' => null])->save();
        }
        actingAs($heir);

        Livewire::test(HeirPages::class)->call('open', $memorial->id)->assertForbidden();
        Livewire::test(HeirPages::class)->set('reportingId', $memorial->id)
            ->set('deathPrecision', 'year')->set('deathValue', '2026')
            ->call('submit')->assertForbidden();
        expect(DeathReport::query()->count())->toBe(0);
    })->with(['not named', 'unconfirmed phone', 'ordinary living page', 'already a memorial']);

    it('sends a guest to sign in', function () {
        get(route('my.heir'))->assertRedirect(route('login'));
    });
});

describe('the admin', function () {
    it('approves: memorial, family-only, owned by the heir, heir list gone', function () {
        $memorial = ownPageNaming('+8801812345678', '+8801912345678');
        $memorial->update(['living_consent_at' => now()]);
        $heir = heir();
        $report = DeathReport::factory()->for($memorial)->create([
            'reporter_id' => $heir->id, 'death_date' => '2026-01-01', 'death_precision' => DatePrecision::About,
        ]);
        actingAs($admin = admin_user());

        Livewire::test(DeathReportQueue::class)->call('approve', $report->id);

        $memorial->refresh();
        expect($memorial->is_living)->toBeFalse()
            ->and($memorial->living_consent_at)->toBeNull()
            ->and($memorial->death_year)->toBe(2026)
            ->and($memorial->death_precision)->toBe(DatePrecision::About)
            ->and($memorial->visibility)->toBe(Visibility::Family)
            ->and($memorial->owner_id)->toBe($heir->id)
            ->and($memorial->subject_user_id)->not->toBeNull()
            ->and($memorial->heirs()->count())->toBe(0);
        expect($report->fresh()?->status)->toBe(DeathReportStatus::Approved)
            ->and($report->fresh()?->decided_by)->toBe($admin->id);

        actingAs($heir);
        get(route('memorials.edit', $memorial))->assertOk();
        get(route('my.heir'))->assertSee(__('heirs.report.approved'));
        actingAs($memorial->subject()->sole());
        get(route('memorials.edit', $memorial))->assertNotFound();
    });

    it('declines: the page stays as it is', function () {
        $memorial = ownPageNaming('+8801812345678');
        $report = DeathReport::factory()->for($memorial)->create(['reporter_id' => ($heir = heir())->id]);
        actingAs(admin_user());

        Livewire::test(DeathReportQueue::class)->call('decline', $report->id);

        expect($report->fresh()?->status)->toBe(DeathReportStatus::Declined)
            ->and($memorial->fresh()?->is_living)->toBeTrue()
            ->and($memorial->fresh()?->owner_id)->not->toBe($heir->id)
            ->and($memorial->heirs()->count())->toBe(1);

        actingAs($heir);
        get(route('my.heir'))->assertSee(__('heirs.report.declined'));
    });

    it('does nothing twice, and declines a report on a page no longer living', function () {
        $memorial = ownPageNaming('+8801812345678');
        $report = DeathReport::factory()->for($memorial)->create();
        $admin = admin_user();

        expect(app(ApproveDeathReport::class)->handle($report, $admin))->toBeTrue()
            ->and(app(ApproveDeathReport::class)->handle($report, $admin))->toBeFalse();

        $other = DeathReport::factory()->for(ownPageNaming())->create();
        $other->memorial->update(['is_living' => false]);
        expect(app(ApproveDeathReport::class)->handle($other, $admin))->toBeFalse()
            ->and($other->fresh()?->status)->toBe(DeathReportStatus::Declined);
    });

    it('lists waiting reports with who sent them and the owner\'s note', function () {
        $memorial = ownPageNaming('+8801812345678');
        DeathReport::factory()->for($memorial)->create(['reporter_id' => heir()->id, 'note' => 'হাসপাতালে']);
        actingAs(admin_user());

        get(route('admin.death-reports'))->assertOk()
            ->assertSee('নিজাম উদ্দিন')->assertSee('০১৮১২৩৪৫৬৭৮')->assertSee('বড় ছেলে')->assertSee('হাসপাতালে')
            ->assertSee('১<span class="sr-only">', false);
    });

    it('is for admins only', function () {
        $report = DeathReport::factory()->create();
        actingAs(User::factory()->create());

        get(route('admin.death-reports'))->assertForbidden();
        Livewire::test(DeathReportQueue::class)->assertForbidden();
        expect($report->fresh()?->status)->toBe(DeathReportStatus::Pending);
    });
});

it('never makes the person who died a member of their own page', function () {
    $page = ownPageNaming('+8801812345678');
    $report = DeathReport::factory()->create(['memorial_id' => $page->id, 'reporter_id' => heir()->id]);

    app(ApproveDeathReport::class)->handle($report, admin_user());

    expect($page->fresh()?->owner_id)->toBe($report->reporter_id)
        ->and($page->members()->count())->toBe(0);
});
