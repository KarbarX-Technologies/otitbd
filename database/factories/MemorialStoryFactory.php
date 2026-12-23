<?php

namespace Database\Factories;

use App\Enums\Audience;
use App\Models\Memorial;
use App\Models\MemorialStory;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A member's story still waiting for approval.
 *
 * @extends Factory<MemorialStory>
 */
class MemorialStoryFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'memorial_id' => Memorial::factory()->familyOnly(),
            'user_id' => User::factory(),
            'body' => 'ভুল পেলে বকতেন না, পাশে বসে আবার লিখতে বলতেন।',
            'author_name' => 'ইমরান চৌধুরী',
            'author_relation' => 'নাতি',
            'show_name' => false,
            'audience' => Audience::Waiting,
        ];
    }
}
