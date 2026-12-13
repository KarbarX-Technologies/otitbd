<?php

use App\Enums\CostCategory;
use App\Livewire\Admin\CostForm;
use App\Models\Cost;
use App\Models\Memorial;
use App\Models\SmsMessage;
use App\Models\User;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertDatabaseHas;
use function Pest\Laravel\assertDatabaseMissing;
use function Pest\Laravel\delete;
use function Pest\Laravel\get;
use function Pest\Laravel\travelTo;

beforeEach(fn () => travelTo('2026-06-15 12:00:00'));

function signInAsCostAdmin(): void
{
    actingAs(User::factory()->create(['is_admin' => true]));
}

describe('the public ledger', function () {
    it('adds up this year, all time and every category exactly, SMS log included', function () {
        Cost::factory()->create(['category' => CostCategory::Server, 'amount_paisa' => 100050, 'spent_on' => '2026-02-01']);
        Cost::factory()->create(['category' => CostCategory::Storage, 'amount_paisa' => 25025, 'spent_on' => '2026-01-01']);
        Cost::factory()->create(['category' => CostCategory::Server, 'amount_paisa' => 50000, 'spent_on' => '2025-12-31']);
        SmsMessage::query()->create(['phone' => '+8801711000000', 'event' => 'otp', 'status' => 'sent', 'cost_paisa' => 35, 'created_at' => '2026-03-01 00:00:00']);
        SmsMessage::query()->create(['phone' => '+8801711000000', 'event' => 'otp', 'status' => 'sent', 'cost_paisa' => 35, 'created_at' => '2025-06-01 00:00:00']);

        get(route('ledger'))->assertOk()
            ->assertViewHas('yearTotalPaisa', 100050 + 25025 + 35)
            ->assertViewHas('allTimeTotalPaisa', 100050 + 25025 + 50000 + 70)
            ->assertViewHas('rows', function (array $rows): bool {
                $rows = array_column($rows, null, 'key');

                return $rows['server'] === ['key' => 'server', 'year' => 100050, 'all' => 150050]
                    && $rows['storage'] === ['key' => 'storage', 'year' => 25025, 'all' => 25025]
                    && $rows['sms'] === ['key' => 'sms', 'year' => 35, 'all' => 70]
                    && $rows['domain'] === ['key' => 'domain', 'year' => 0, 'all' => 0];
            });
    });

    it('divides this year by every page, whatever its visibility, rounding to the nearest paisa', function () {
        Cost::factory()->create(['amount_paisa' => 100000]);
        Memorial::factory()->create();
        Memorial::factory()->familyOnly()->create();
        Memorial::factory()->living()->create();

        get(route('ledger'))->assertViewHas('memorialCount', 3)->assertViewHas('costPerMemorialPaisa', 33333);
    });

    it('shows no cost per page, and no error, before any page exists', function () {
        Cost::factory()->create();

        get(route('ledger'))->assertOk()
            ->assertViewHas('costPerMemorialPaisa', null)
            ->assertSee(__('ledger.per_memorial_none'));
    });

    it('is open to everyone and shows amounts and dates in Bengali numerals', function () {
        Cost::factory()->create(['amount_paisa' => 120050, 'spent_on' => '2026-03-14', 'note' => 'মার্চের সার্ভার']);

        get(route('ledger'))->assertOk()
            ->assertSee('৳১,২০০.৫০')
            ->assertSee('১৪')
            ->assertSee('মার্চের সার্ভার')
            ->assertDontSee('1,200.50');
    });

    it('says so quietly when nothing has been spent yet', function () {
        get(route('ledger'))->assertOk()->assertSee(__('ledger.empty'));
    });
});

describe('who can record costs', function () {
    it('opens the list and the forms for an admin', function () {
        $cost = Cost::factory()->create();
        signInAsCostAdmin();

        get(route('admin.costs.index'))->assertOk();
        get(route('admin.costs.create'))->assertOk()->assertSee('wire:submit="save"', false);
        get(route('admin.costs.edit', $cost))->assertOk()->assertSee('wire:submit="save"', false);
    });

    it('is closed to anyone who is not an admin, the form itself included', function () {
        $cost = Cost::factory()->create();
        actingAs(User::factory()->create());

        get(route('admin.costs.index'))->assertForbidden();
        get(route('admin.costs.create'))->assertForbidden();
        get(route('admin.costs.edit', $cost))->assertForbidden();
        delete(route('admin.costs.destroy', $cost))->assertForbidden();
        Livewire::test(CostForm::class)->assertForbidden();

        assertDatabaseHas('costs', ['id' => $cost->id]);
    });

    it('sends a guest to log in', function () {
        get(route('admin.costs.index'))->assertRedirect(route('login'));
    });
});

describe('recording a cost', function () {
    it('keeps the typed taka as exact paisa, reading Bengali digits', function () {
        signInAsCostAdmin();

        Livewire::test(CostForm::class)
            ->set('category', 'domain')->set('amount', '১৫০০.৫০')->set('spentOn', '2026-06-01')->set('note', 'otitbd.com')
            ->call('save')->assertHasNoErrors()->assertRedirect(route('admin.costs.index'));

        $cost = Cost::sole();
        expect($cost->category)->toBe(CostCategory::Domain)
            ->and($cost->amount_paisa)->toBe(150050)
            ->and($cost->spent_on->toDateString())->toBe('2026-06-01')
            ->and($cost->note)->toBe('otitbd.com');
    });

    it('refuses an amount that is not a positive taka figure', function (string $amount) {
        signInAsCostAdmin();

        Livewire::test(CostForm::class)
            ->set('category', 'server')->set('amount', $amount)
            ->call('save')->assertHasErrors('amount');

        expect(Cost::query()->count())->toBe(0);
    })->with(['', '-5', 'abc', '12.345', '0', '0.00']);

    it('refuses SMS, an unknown category, and a date after today', function () {
        signInAsCostAdmin();

        Livewire::test(CostForm::class)->set('category', 'sms')->set('amount', '10')->call('save')->assertHasErrors('category');
        Livewire::test(CostForm::class)->set('category', 'server')->set('amount', '10')->set('spentOn', '2026-06-16')->call('save')->assertHasErrors('spentOn');

        expect(Cost::query()->count())->toBe(0);
    });

    it('corrects and deletes a cost', function () {
        $cost = Cost::factory()->create(['amount_paisa' => 100000]);
        signInAsCostAdmin();

        Livewire::test(CostForm::class, ['cost' => $cost])
            ->assertSet('amount', '1000.00')
            ->set('amount', '999.99')->call('save')->assertHasNoErrors();
        expect($cost->refresh()->amount_paisa)->toBe(99999);

        delete(route('admin.costs.destroy', $cost))->assertRedirect(route('admin.costs.index'));
        assertDatabaseMissing('costs', ['id' => $cost->id]);
    });
});
