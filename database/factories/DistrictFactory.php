<?php

namespace Database\Factories;

use App\Models\District;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<District>
 */
class DistrictFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->city();

        return [
            'slug' => str($name)->slug()->toString(),
            'name_en' => $name,
            'name_bn' => $name.' জেলা',
            'division' => 'Dhaka',
            'lat' => 23.8,
            'lng' => 90.4,
            'aliases' => [],
        ];
    }
}
