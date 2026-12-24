<?php

namespace Database\Factories;

use App\Enums\Gender;
use App\Models\Memorial;
use App\Models\Person;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Someone who has passed away and has only a name.
 *
 * @extends Factory<Person>
 */
class PersonFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'home_memorial_id' => Memorial::factory(),
            'name_bn' => 'রহিম উদ্দিন',
            'gender' => Gender::Male,
            'is_living' => false,
        ];
    }

    public function living(): static
    {
        return $this->state(['is_living' => true]);
    }

    public function female(): static
    {
        return $this->state(['gender' => Gender::Female, 'name_bn' => 'সখিনা বেগম']);
    }
}
