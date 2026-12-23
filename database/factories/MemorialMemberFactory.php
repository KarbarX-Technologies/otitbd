<?php

namespace Database\Factories;

use App\Enums\MemberStatus;
use App\Models\Memorial;
use App\Models\MemorialMember;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A relative who has joined; pending() is one still waiting for a yes.
 *
 * @extends Factory<MemorialMember>
 */
class MemorialMemberFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'memorial_id' => Memorial::factory()->familyOnly(),
            'user_id' => User::factory(),
            'name' => 'ইমরান চৌধুরী',
            'relation' => 'নাতি',
            'status' => MemberStatus::Active,
        ];
    }

    public function pending(): static
    {
        return $this->state(['status' => MemberStatus::Pending]);
    }
}
