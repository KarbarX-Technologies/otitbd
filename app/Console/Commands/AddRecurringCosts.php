<?php

namespace App\Console\Commands;

use App\Models\Cost;
use App\Models\RecurringCost;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Adds every repeating bill that is due (today in Dhaka, or missed earlier) to the public
 * cost ledger, one entry per due date, then moves its next due date forward.
 */
#[Signature('otitbd:add-recurring-costs')]
#[Description('Add repeating bills that are due to the cost ledger')]
class AddRecurringCosts extends Command
{
    public function handle(): int
    {
        $today = now(config('app.display_timezone'))->toDateString();
        $added = 0;

        RecurringCost::query()->where('next_due_on', '<=', $today)->pluck('id')
            ->each(function (int $id) use ($today, &$added): void {
                DB::transaction(function () use ($id, $today, &$added): void {
                    $bill = RecurringCost::query()->lockForUpdate()->find($id);

                    while ($bill !== null && $bill->next_due_on->toDateString() <= $today) {
                        $cost = Cost::query()->firstOrCreate(
                            ['recurring_cost_id' => $bill->id, 'spent_on' => $bill->next_due_on->toDateString()],
                            ['category' => $bill->category, 'amount_paisa' => $bill->amount_paisa, 'note' => $bill->note],
                        );
                        if ($cost->wasRecentlyCreated) {
                            $added++;
                        }

                        $bill->next_due_on = $bill->every->after($bill->next_due_on);
                        $bill->save();
                    }
                });
            });

        $this->info("{$added} cost(s) added.");

        return self::SUCCESS;
    }
}
