<?php

namespace Database\Factories;

use App\Models\Occasion;
use App\Models\OccasionGuest;
use App\Models\Person;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<OccasionGuest> */
class OccasionGuestFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'occasion_id' => Occasion::factory(),
            'person_id' => Person::factory()->living(),
        ];
    }
}
