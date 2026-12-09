<?php

namespace Database\Factories;

use App\Models\District;
use App\Models\Upazila;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Upazila>
 */
class UpazilaFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->city();

        return [
            'district_id' => District::factory(),
            'slug' => str($name)->slug()->toString(),
            'name_en' => $name,
            'name_bn' => $name.' উপজেলা',
            'lat' => 23.8,
            'lng' => 90.4,
            'aliases' => [],
        ];
    }
}
