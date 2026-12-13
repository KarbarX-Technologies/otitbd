<?php

use App\Enums\CostCategory;
use App\Enums\CostRepeat;
use App\Livewire\Admin\RecurringCostForm;
use App\Models\Cost;
use App\Models\RecurringCost;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\artisan;
use function Pest\Laravel\assertDatabaseCount;
use function Pest\Laravel\assertDatabaseHas;
use function Pest\Laravel\assertDatabaseMissing;
use function Pest\Laravel\delete;
use function Pest\Laravel\get;
use function Pest\Laravel\travelTo;

/** 10:00 in Dhaka on the given day. */
function dhakaMorning(string $date): void
{
    travelTo(CarbonImmutable::parse($date.' 10:00:00', 'Asia/Dhaka')->utc());
}

function signInAsRecurringAdmin(): void
{
    actingAs(User::factory()->create(['is_admin' => true]));
}

describe('the daily job', function () {
    it('adds a bill on its due date and not before', function () {
        $bill = RecurringCost::factory()->create(['amount_paisa' => 150000, 'next_due_on' => '2026-07-01', 'note' => 'VPS']);

        dhakaMorning('2026-06-30');
        artisan('otitbd:add-recurring-costs')->assertSuccessful();
        assertDatabaseCount('costs', 0);

        dhakaMorning('2026-07-01');
        artisan('otitbd:add-recurring-costs')->assertSuccessful();
        assertDatabaseHas('costs', [
            'recurring_cost_id' => $bill->id, 'category' => 'server', 'amount_paisa' => 150000,
            'spent_on' => '2026-07-01', 'note' => 'VPS',
        ]);
        expect($bill->fresh()->next_due_on->toDateString())->toBe('2026-08-01');
    });

    it('uses the Dhaka date, not UTC', function () {
        RecurringCost::factory()->create(['next_due_on' => '2026-07-01']);

        travelTo('2026-06-30 19:00:00'); // 01:00 on 1 July in Dhaka
        artisan('otitbd:add-recurring-costs');

        assertDatabaseHas('costs', ['spent_on' => '2026-07-01']);
    });

    it('never adds the same bill twice for one date', function () {
        RecurringCost::factory()->create(['next_due_on' => '2026-07-01']);
        dhakaMorning('2026-07-01');

        artisan('otitbd:add-recurring-costs');
        artisan('otitbd:add-recurring-costs');

        assertDatabaseCount('costs', 1);
    });

    it('adds missed months, each on its own date', function () {
        $bill = RecurringCost::factory()->create(['next_due_on' => '2026-05-10']);
        dhakaMorning('2026-07-15');

        artisan('otitbd:add-recurring-costs');

        expect(Cost::query()->orderBy('spent_on')->pluck('spent_on')->map->toDateString()->all())
            ->toBe(['2026-05-10', '2026-06-10', '2026-07-10'])
            ->and($bill->fresh()->next_due_on->toDateString())->toBe('2026-08-10');
    });

    it('moves a yearly bill forward one year', function () {
        $bill = RecurringCost::factory()->create(['category' => CostCategory::Domain, 'every' => CostRepeat::Year, 'next_due_on' => '2026-03-28']);
        dhakaMorning('2026-03-28');

        artisan('otitbd:add-recurring-costs');

        assertDatabaseHas('costs', ['category' => 'domain', 'spent_on' => '2026-03-28']);
        expect($bill->fresh()->next_due_on->toDateString())->toBe('2027-03-28');
    });

    it('uses a new amount only for entries added after the change', function () {
        $bill = RecurringCost::factory()->create(['amount_paisa' => 100000, 'next_due_on' => '2026-06-01']);
        dhakaMorning('2026-06-01');
        artisan('otitbd:add-recurring-costs');

        $bill->update(['amount_paisa' => 180000]);
        dhakaMorning('2026-07-01');
        artisan('otitbd:add-recurring-costs');

        assertDatabaseHas('costs', ['spent_on' => '2026-06-01', 'amount_paisa' => 100000]);
        assertDatabaseHas('costs', ['spent_on' => '2026-07-01', 'amount_paisa' => 180000]);
    });

    it('runs every day', function () {
        $commands = collect(app(Schedule::class)->events())->map(fn (Event $event): string => (string) $event->command);

        expect($commands->contains(fn (string $command): bool => str_contains($command, 'otitbd:add-recurring-costs')))->toBeTrue();
    });
});

describe('the admin pages', function () {
    beforeEach(fn () => dhakaMorning('2026-06-15'));

    it('saves a new repeating bill, typed in Bengali digits', function () {
        signInAsRecurringAdmin();

        Livewire::test(RecurringCostForm::class)
            ->set('category', 'server')
            ->set('amount', '১২০০.৫০')
            ->set('every', 'month')
            ->set('nextDueOn', '২০২৬-০৭-০১')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('admin.costs.index'));

        assertDatabaseHas('recurring_costs', ['category' => 'server', 'amount_paisa' => 120050, 'every' => 'month', 'next_due_on' => '2026-07-01']);
    });

    it('changes the amount of an existing bill without touching past costs', function () {
        signInAsRecurringAdmin();
        $bill = RecurringCost::factory()->create(['amount_paisa' => 100000]);
        Cost::factory()->create(['recurring_cost_id' => $bill->id, 'amount_paisa' => 100000, 'spent_on' => '2026-06-01']);

        Livewire::test(RecurringCostForm::class, ['recurringCost' => $bill])
            ->assertSet('amount', '1000.00')
            ->set('amount', '1800')
            ->call('save')
            ->assertHasNoErrors();

        expect($bill->fresh()->amount_paisa)->toBe(180000);
        assertDatabaseHas('costs', ['recurring_cost_id' => $bill->id, 'amount_paisa' => 100000]);
    });

    it('rejects a bad amount, a day after the 28th and an unknown frequency', function () {
        signInAsRecurringAdmin();

        Livewire::test(RecurringCostForm::class)
            ->set('category', 'server')
            ->set('amount', '12.345')
            ->set('every', 'week')
            ->set('nextDueOn', '2026-07-31')
            ->call('save')
            ->assertHasErrors(['every']);

        Livewire::test(RecurringCostForm::class)
            ->set('category', 'server')
            ->set('amount', '1200')
            ->set('nextDueOn', '2026-07-31')
            ->call('save')
            ->assertHasErrors(['nextDueOn']);

        Livewire::test(RecurringCostForm::class)
            ->set('category', 'server')
            ->set('amount', '12.345')
            ->set('nextDueOn', '2026-07-01')
            ->call('save')
            ->assertHasErrors(['amount']);

        assertDatabaseCount('recurring_costs', 0);
    });

    it('stops a bill and keeps the costs it already added', function () {
        signInAsRecurringAdmin();
        $bill = RecurringCost::factory()->create();
        $cost = Cost::factory()->create(['recurring_cost_id' => $bill->id]);

        delete(route('admin.costs.recurring.destroy', $bill))->assertRedirect(route('admin.costs.index'));

        assertDatabaseMissing('recurring_costs', ['id' => $bill->id]);
        assertDatabaseHas('costs', ['id' => $cost->id, 'recurring_cost_id' => null]);
    });

    it('lists repeating bills on the costs page', function () {
        signInAsRecurringAdmin();
        RecurringCost::factory()->create(['note' => 'Hetzner VPS']);

        get(route('admin.costs.index'))->assertOk()->assertSee('Hetzner VPS')->assertSee(__('admin.recurring.heading'));
        get(route('admin.costs.recurring.create'))->assertOk();
    });

    it('keeps everyone but admins out', function () {
        $bill = RecurringCost::factory()->create();

        get(route('admin.costs.recurring.create'))->assertRedirect(route('login'));
        delete(route('admin.costs.recurring.destroy', $bill))->assertRedirect(route('login'));

        actingAs(User::factory()->create());
        get(route('admin.costs.recurring.create'))->assertForbidden();
        get(route('admin.costs.recurring.edit', $bill))->assertForbidden();
        delete(route('admin.costs.recurring.destroy', $bill))->assertForbidden();
        Livewire::test(RecurringCostForm::class)->assertForbidden();

        assertDatabaseHas('recurring_costs', ['id' => $bill->id]);
    });
});
