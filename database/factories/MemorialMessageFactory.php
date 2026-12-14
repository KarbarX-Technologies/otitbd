<?php

namespace Database\Factories;

use App\Models\Memorial;
use App\Models\MemorialMessage;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A visitor's message waiting for approval. approved() gives one the family let through.
 *
 * @extends Factory<MemorialMessage>
 */
class MemorialMessageFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'memorial_id' => Memorial::factory(),
            'author_name' => 'করিম উদ্দিন',
            'body' => 'আপনাকে সবসময় মনে পড়ে।',
        ];
    }

    public function approved(): static
    {
        return $this->state(['approved_at' => now()]);
    }
}
