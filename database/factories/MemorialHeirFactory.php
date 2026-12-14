<?php

namespace Database\Factories;

use App\Models\Memorial;
use App\Models\MemorialHeir;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * An heir named on someone's own page.
 *
 * @extends Factory<MemorialHeir>
 */
class MemorialHeirFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'memorial_id' => Memorial::factory()->living()->familyOnly(),
            'phone' => '+8801'.fake()->unique()->numerify('7########'),
            'note' => null,
        ];
    }
}
