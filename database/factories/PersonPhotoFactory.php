<?php

namespace Database\Factories;

use App\Enums\MediaStatus;
use App\Models\Person;
use App\Models\PersonPhoto;
use App\Support\MediaStore;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * A ready photo kept on our own disk.
 *
 * @extends Factory<PersonPhoto>
 */
class PersonPhotoFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'person_id' => Person::factory()->living(),
            'status' => MediaStatus::Ready,
            'disk' => MediaStore::LOCAL,
            'path' => 'people/'.Str::random(32).'.webp',
            'size_bytes' => 25_000,
        ];
    }

    /** The browser has the address but has not said the file is there. */
    public function uploading(): static
    {
        return $this->state([
            'status' => MediaStatus::Uploading,
            'upload_path' => 'uploads/people/'.Str::random(40),
            'path' => null,
            'size_bytes' => null,
        ]);
    }
}
