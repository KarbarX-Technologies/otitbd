<?php

use App\Enums\ContributionMethod;
use App\Enums\ContributionStatus;
use App\Enums\CostCategory;
use App\Livewire\Admin\ContributionQueue;
use App\Livewire\Admin\PaymentDetailsForm;
use App\Livewire\ContributeForm;
use App\Models\Contribution;
use App\Models\Cost;
use App\Models\Memorial;
use App\Models\User;
use App\Support\PaymentDetails;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\artisan;
use function Pest\Laravel\get;
use function Pest\Laravel\travel;
use function Pest\Laravel\travelTo;

beforeEach(function () {
    travelTo('2026-06-15 12:00:00');
    $disk = Storage::fake('local');
    $disk->buildTemporaryUploadUrlsUsing(fn (string $path): array => ['url' => 'https://upload.test/'.$path, 'headers' => []]);
    $disk->buildTemporaryUrlsUsing(fn (string $path): string => 'https://files.test/'.$path.'?expires=soon');
});

/**
 * The gift form, as opened from a page's Contribute link (or with no page).
 *
 * @param  array{page?: string, pageKey?: string}  $link
 * @return Testable<ContributeForm>
 */
function giftForm(array $link = []): Testable
{
    return Livewire::test(ContributeForm::class, $link);
}

/**
 * Fill in and send the gift form.
 *
 * @param  array<string, string|bool>  $fields
 * @param  array{page?: string, pageKey?: string}  $link
 * @return Testable<ContributeForm>
 */
function sendGift(array $fields = [], array $link = []): Testable
{
    $form = giftForm($link);
    foreach (['method' => 'bkash', 'senderPhone' => '01711111111', 'amount' => '500', 'transactionId' => 'abc123xyz9', ...$fields] as $name => $value) {
        $form->set($name, $value);
    }

    return $form->call('submitGift');
}

function signInAsGiftAdmin(): User
{
    $admin = User::factory()->create(['is_admin' => true]);
    actingAs($admin);

    return $admin;
}

describe('the gift form', function () {
    it('keeps a bKash gift as waiting, in paisa, with the number in E.164', function () {
        sendGift(['amount' => '১,২০০.৫০'])->assertHasNoErrors()->call('done')->assertRedirect(route('contribute'));

        $gift = Contribution::query()->sole();
        expect($gift->status)->toBe(ContributionStatus::Pending)
            ->and($gift->method)->toBe(ContributionMethod::Bkash)
            ->and($gift->amount_paisa)->toBe(120050)
            ->and($gift->sender_phone)->toBe('+8801711111111')
            ->and($gift->transaction_id)->toBe('ABC123XYZ9')
            ->and($gift->memorial_id)->toBeNull();
    });

    it('takes a bank transfer with a reference and no bKash number', function () {
        sendGift(['method' => 'bank', 'senderPhone' => '', 'transactionId' => 'REF 7781'])->assertHasNoErrors();

        $gift = Contribution::query()->sole();
        expect($gift->method)->toBe(ContributionMethod::Bank)
            ->and($gift->sender_phone)->toBeNull()
            ->and($gift->transaction_id)->toBe('REF7781');
    });

    it('refuses a bad number, amount or transaction id', function () {
        sendGift(['senderPhone' => '12345'])->assertHasErrors('senderPhone');
        sendGift(['amount' => '0'])->assertHasErrors('amount');
        sendGift(['amount' => 'many'])->assertHasErrors('amount');
        sendGift(['transactionId' => ''])->assertHasErrors('transactionId');

        expect(Contribution::query()->count())->toBe(0);
    });

    it('refuses a transaction id already sent, unless that one was declined', function () {
        sendGift()->assertHasNoErrors();
        sendGift(['transactionId' => ' abc123XYZ9 '])->assertHasErrors('transactionId');

        Contribution::query()->update(['status' => ContributionStatus::Declined]);
        sendGift()->assertHasNoErrors();

        expect(Contribution::query()->count())->toBe(2);
    });

    it('stops one address after too many gifts in an hour', function () {
        foreach (range(1, ContributeForm::MAX_PER_HOUR) as $n) {
            sendGift(['transactionId' => 'TRX'.$n])->assertHasNoErrors();
        }
        sendGift(['transactionId' => 'TRXLAST'])->assertHasErrors('limit');
    });

    it('gives to a public page named in the link', function () {
        $page = Memorial::factory()->create(['name_bn' => 'রহিমা বেগম']);

        Livewire::test(ContributeForm::class, ['page' => $page->getRouteKey()])->assertSee('রহিমা বেগম');
        sendGift([], ['page' => $page->getRouteKey()])->assertHasNoErrors();

        expect(Contribution::query()->sole()->memorial_id)->toBe($page->id);
    });

    it('gives to a link-only page only with its key, and never names it otherwise', function () {
        $page = Memorial::factory()->linkOnly()->create(['name_bn' => 'গোপন নাম']);

        Livewire::test(ContributeForm::class, ['page' => $page->getRouteKey()])->assertDontSee('গোপন নাম');
        sendGift([], ['page' => $page->getRouteKey()])->assertHasNoErrors();
        expect(Contribution::query()->latest('id')->first()->memorial_id)->toBeNull();

        sendGift(['transactionId' => 'OTHER1'], ['page' => $page->getRouteKey(), 'pageKey' => $page->link_token])->assertHasNoErrors();
        expect(Contribution::query()->latest('id')->first()->memorial_id)->toBe($page->id);
    });

    it('never names a family-only page to someone outside the family', function () {
        $page = Memorial::factory()->familyOnly()->create(['name_bn' => 'পারিবারিক নাম']);

        Livewire::test(ContributeForm::class, ['page' => $page->getRouteKey()])->assertDontSee('পারিবারিক নাম');
        sendGift([], ['page' => $page->getRouteKey()])->assertHasNoErrors();

        expect(Contribution::query()->sole()->memorial_id)->toBeNull();
    });

    it('takes one receipt straight to private storage', function () {
        $form = sendGift()->assertHasNoErrors();
        $start = $form->instance()->startFile('receipt.jpg', 2048, 'image/jpeg');

        expect($start['url'])->toStartWith('https://upload.test/receipts/');
        Storage::disk('local')->put(Contribution::query()->sole()->receipt_path, str_repeat('x', 2048));
        $form->call('finishFile', $start['id']);

        $gift = Contribution::query()->sole();
        expect($gift->receipt_uploaded_at)->not->toBeNull();
        expect($form->instance()->startFile('second.jpg', 2048, 'image/jpeg'))->toHaveKey('error');
    });

    it('refuses a receipt of the wrong type or too big', function () {
        $form = sendGift()->assertHasNoErrors();

        expect($form->instance()->startFile('a.exe', 100, 'application/x-msdownload'))->toHaveKey('error')
            ->and($form->instance()->startFile('a.jpg', 50 * 1024 * 1024, 'image/jpeg'))->toHaveKey('error');
    });

    it('takes no receipt before a gift is sent', function () {
        $form = giftForm();

        expect($form->instance()->startFile('a.jpg', 100, 'image/jpeg'))->toHaveKey('error');
    });
});

describe('payment details', function () {
    it('are set by an admin and shown on the contribute page', function () {
        signInAsGiftAdmin();

        Livewire::test(PaymentDetailsForm::class)
            ->set('bkashNumber', '০১৭১১২২২৩৩৩')->set('bkashType', 'personal')
            ->set('bankDetails', "Sonali Bank, Dhaka branch\nA/C 0001234")
            ->call('save')->assertHasNoErrors();

        expect(PaymentDetails::bkashNumber())->toBe('+8801711222333');

        get(route('contribute'))->assertOk()
            ->assertSee('০১৭১১২২২৩৩৩')
            ->assertSee('Sonali Bank, Dhaka branch');
    });

    it('refuses a bad bKash number', function () {
        signInAsGiftAdmin();

        Livewire::test(PaymentDetailsForm::class)->set('bkashNumber', '999')->call('save')->assertHasErrors('bkashNumber');
    });

    it('cannot be changed by someone who is not an admin', function () {
        actingAs(User::factory()->create());

        Livewire::test(PaymentDetailsForm::class)->assertForbidden();
    });
});

describe('the admin queue', function () {
    it('is for admins only', function () {
        get(route('admin.contributions'))->assertRedirect(route('login'));
        actingAs(User::factory()->create());
        get(route('admin.contributions'))->assertForbidden();
        Livewire::test(ContributionQueue::class)->assertForbidden();
    });

    it('approves a gift and moves the page\'s funded-until year', function () {
        $page = Memorial::factory()->create(['funded_until' => 2027]);
        $gift = Contribution::factory()->for($page)->create();
        $admin = signInAsGiftAdmin();

        get(route('admin.contributions'))->assertOk()->assertSee($gift->transaction_id);

        Livewire::test(ContributionQueue::class)
            ->set("fundedUntil.{$gift->id}", '২০৩০')
            ->call('approve', $gift->id)->assertHasNoErrors();

        $gift->refresh();
        expect($gift->status)->toBe(ContributionStatus::Approved)
            ->and($gift->decided_by)->toBe($admin->id)
            ->and($gift->decided_at)->not->toBeNull()
            ->and($page->refresh()->funded_until)->toBe(2030);
    });

    it('leaves the year alone when the admin leaves it as it was', function () {
        $page = Memorial::factory()->create(['funded_until' => 2027]);
        $gift = Contribution::factory()->for($page)->create();
        signInAsGiftAdmin();

        Livewire::test(ContributionQueue::class)->call('approve', $gift->id)->assertHasNoErrors();

        expect($page->refresh()->funded_until)->toBe(2027);
    });

    it('refuses a year in the past', function () {
        $gift = Contribution::factory()->for(Memorial::factory())->create();
        signInAsGiftAdmin();

        Livewire::test(ContributionQueue::class)->set("fundedUntil.{$gift->id}", '2020')
            ->call('approve', $gift->id)->assertHasErrors("fundedUntil.{$gift->id}");

        expect($gift->refresh()->status)->toBe(ContributionStatus::Pending);
    });

    it('approves the amount the admin corrects, as seen in the statement', function () {
        $gift = Contribution::factory()->create(['amount_paisa' => 50000]);
        signInAsGiftAdmin();

        Livewire::test(ContributionQueue::class)
            ->assertSet("amounts.{$gift->id}", '500.00')
            ->set("amounts.{$gift->id}", '৪৫০')
            ->call('approve', $gift->id)->assertHasNoErrors();

        expect($gift->refresh()->amount_paisa)->toBe(45000)
            ->and($gift->status)->toBe(ContributionStatus::Approved);
    });

    it('refuses a corrected amount that is not an amount', function () {
        $gift = Contribution::factory()->create(['amount_paisa' => 50000]);
        signInAsGiftAdmin();

        Livewire::test(ContributionQueue::class)->set("amounts.{$gift->id}", '0')
            ->call('approve', $gift->id)->assertHasErrors("amounts.{$gift->id}");

        expect($gift->refresh()->status)->toBe(ContributionStatus::Pending)
            ->and($gift->amount_paisa)->toBe(50000);
    });

    it('records the bKash fee typed on approval as a payment fee in the ledger', function () {
        $gift = Contribution::factory()->create(['amount_paisa' => 100000]);
        signInAsGiftAdmin();

        Livewire::test(ContributionQueue::class)
            ->set("fees.{$gift->id}", '১৮.৫০')
            ->call('approve', $gift->id)->assertHasNoErrors();

        $fee = Cost::query()->sole();
        expect($fee->category)->toBe(CostCategory::PaymentFees)
            ->and($fee->amount_paisa)->toBe(1850)
            ->and($fee->spent_on->toDateString())->toBe('2026-06-15')
            ->and($fee->note)->toContain('বিকাশ');

        get(route('ledger'))->assertViewHas('rows', fn (array $rows): bool => array_column($rows, null, 'key')['payment_fees']['year'] === 1850);
    });

    it('records no fee when none is typed, and refuses a fee above the gift', function () {
        $gift = Contribution::factory()->create(['amount_paisa' => 10000]);
        $other = Contribution::factory()->create();
        signInAsGiftAdmin();

        Livewire::test(ContributionQueue::class)->set("fees.{$gift->id}", '200')
            ->call('approve', $gift->id)->assertHasErrors("fees.{$gift->id}")
            ->call('approve', $other->id)->assertHasNoErrors();

        expect($gift->refresh()->status)->toBe(ContributionStatus::Pending)
            ->and(Cost::query()->count())->toBe(0);
    });

    it('declines a gift, and a decided gift cannot be decided again', function () {
        $gift = Contribution::factory()->create();
        signInAsGiftAdmin();

        Livewire::test(ContributionQueue::class)->call('decline', $gift->id)->call('approve', $gift->id);

        expect($gift->refresh()->status)->toBe(ContributionStatus::Declined);
    });

    it('opens a receipt by a short link, for admins only', function () {
        $gift = Contribution::factory()->withReceipt()->create();

        actingAs(User::factory()->create());
        get(route('admin.contributions.receipt', $gift))->assertForbidden();

        signInAsGiftAdmin();
        get(route('admin.contributions.receipt', $gift))->assertRedirect('https://files.test/'.$gift->receipt_path.'?expires=soon');
    });
});

describe('the public ledger', function () {
    it('counts and lists approved gifts only', function () {
        Contribution::factory()->approved()->create(['amount_paisa' => 50000]);
        Contribution::factory()->approved()->create(['amount_paisa' => 20000, 'decided_at' => '2025-12-01 00:00:00']);
        Contribution::factory()->create(['amount_paisa' => 99900]);
        Contribution::factory()->declined()->create(['amount_paisa' => 88800]);

        get(route('ledger'))->assertOk()
            ->assertViewHas('receivedYearPaisa', 50000)
            ->assertViewHas('receivedAllPaisa', 70000)
            ->assertViewHas('balancePaisa', 70000)
            ->assertViewHas('gifts', fn ($gifts): bool => $gifts->count() === 2);
    });

    it('never shows the number or transaction id, and a name only by consent', function () {
        Contribution::factory()->approved()->create(['donor_name' => 'করিম সাহেব', 'show_name' => false, 'transaction_id' => 'SECRETTRX1', 'sender_phone' => '+8801799999999']);
        Contribution::factory()->approved()->create(['donor_name' => 'রাজিয়া খাতুন', 'show_name' => true, 'transaction_id' => 'SECRETTRX2']);

        get(route('ledger'))->assertOk()
            ->assertDontSee('SECRETTRX1')->assertDontSee('SECRETTRX2')
            ->assertDontSee('01799999999')->assertDontSee('০১৭৯৯৯৯৯৯৯৯')
            ->assertDontSee('করিম সাহেব')
            ->assertSee('রাজিয়া খাতুন');
    });

    it('names a page only when it is publicly listed', function () {
        Contribution::factory()->approved()->for(Memorial::factory()->state(['name_bn' => 'প্রকাশ্য নাম']))->create();
        Contribution::factory()->approved()->for(Memorial::factory()->familyOnly()->state(['name_bn' => 'পারিবারিক নাম']))->create();
        Contribution::factory()->approved()->for(Memorial::factory()->linkOnly()->state(['name_bn' => 'লিংকের নাম']))->create();

        get(route('ledger'))->assertOk()
            ->assertSee('প্রকাশ্য নাম')
            ->assertDontSee('পারিবারিক নাম')
            ->assertDontSee('লিংকের নাম');
    });
});

describe('receipts are pruned', function () {
    it('30 days after the decision, keeping the gift', function () {
        $gift = Contribution::factory()->approved()->withReceipt()->create(['decided_at' => now()]);
        $waiting = Contribution::factory()->withReceipt()->create();

        travel(31)->days();
        artisan('otitbd:prune-receipts')->assertSuccessful();

        Storage::disk('local')->assertMissing($gift->receipt_path);
        Storage::disk('local')->assertExists($waiting->receipt_path);
        expect($gift->refresh()->receipt_path)->toBeNull()
            ->and($gift->exists)->toBeTrue();
    });
});

describe('the contribute link on a page', function () {
    it('carries the page, and a link-only page\'s key, to the form', function () {
        $public = Memorial::factory()->create(['name_bn' => 'রহিমা বেগম']);
        $link = Memorial::factory()->linkOnly()->create(['name_bn' => 'লিংকের মানুষ']);

        get(route('memorials.show', $public))->assertSee(route('contribute', ['m' => $public]), false);
        get(route('contribute', ['m' => $public]))->assertOk()->assertSee('রহিমা বেগম');
        get(route('contribute', ['m' => $link]))->assertOk()->assertDontSee('লিংকের মানুষ');
        get(route('contribute', ['m' => $link, 'key' => $link->link_token]))->assertOk()->assertSee('লিংকের মানুষ');
    });
});

describe('the admin dashboard', function () {
    it('links to the gifts waiting, counting only waiting ones', function () {
        Contribution::factory()->count(2)->create();
        Contribution::factory()->approved()->create();
        Contribution::factory()->declined()->create();
        signInAsGiftAdmin();

        get(route('admin.dashboard'))->assertOk()
            ->assertSee('২টি অবদান যাচাইয়ের অপেক্ষায়')
            ->assertSee(route('admin.contributions').'" class="self-start', false);
    });

    it('says nothing when no gift is waiting', function () {
        Contribution::factory()->approved()->create();
        signInAsGiftAdmin();

        get(route('admin.dashboard'))->assertOk()->assertDontSee(route('admin.contributions').'" class="self-start', false);
    });
});
