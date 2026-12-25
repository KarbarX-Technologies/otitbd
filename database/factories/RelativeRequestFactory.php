<?php

namespace Database\Factories;

use App\Enums\RelativeRequestStatus;
use App\Models\RelativeRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RelativeRequest>
 */
class RelativeRequestFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return ['asker_id' => User::factory(), 'phone' => '+8801700000000', 'status' => RelativeRequestStatus::Sent];
    }
}
