<?php

namespace Database\Factories;

use App\Models\Union;
use App\Models\Upazila;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Union>
 */
class UnionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->city();

        return [
            'upazila_id' => Upazila::factory(),
            'slug' => str($name)->slug()->toString(),
            'name_en' => $name,
            'name_bn' => $name.' ইউনিয়ন',
            'lat' => 23.8,
            'lng' => 90.4,
        ];
    }
}
