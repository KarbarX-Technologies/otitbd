<?php

namespace Database\Factories;

use App\Enums\CostCategory;
use App\Enums\CostRepeat;
use App\Models\RecurringCost;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Monthly server rent, due on the 1st of next month.
 *
 * @extends Factory<RecurringCost>
 */
class RecurringCostFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'category' => CostCategory::Server,
            'amount_paisa' => 120000,
            'every' => CostRepeat::Month,
            'next_due_on' => now(config('app.display_timezone'))->addMonthNoOverflow()->startOfMonth()->toDateString(),
            'note' => null,
        ];
    }
}
