<?php

namespace Database\Factories;

use App\Models\Memorial;
use App\Models\Occasion;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Occasion> */
class OccasionFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'memorial_id' => Memorial::factory()->familyOnly(),
            'name' => 'বোনের বিয়ে',
        ];
    }
}
