<?php

namespace Database\Factories;

use App\Enums\DatePrecision;
use App\Enums\DeathReportStatus;
use App\Models\DeathReport;
use App\Models\Memorial;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A waiting death report on someone's own page.
 *
 * @extends Factory<DeathReport>
 */
class DeathReportFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'memorial_id' => Memorial::factory()->living()->familyOnly(),
            'reporter_id' => User::factory(),
            'death_date' => '2026-12-01',
            'death_precision' => DatePrecision::Day,
            'note' => null,
            'status' => DeathReportStatus::Pending,
        ];
    }
}
