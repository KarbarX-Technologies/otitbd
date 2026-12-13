<?php

namespace Database\Factories;

use App\Enums\CostCategory;
use App\Models\Cost;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A month of server rent.
 *
 * @extends Factory<Cost>
 */
class CostFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'category' => CostCategory::Server,
            'amount_paisa' => 120000,
            'spent_on' => now(config('app.display_timezone'))->toDateString(),
            'note' => null,
        ];
    }
}
