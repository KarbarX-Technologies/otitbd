<?php

namespace Database\Factories;

use App\Enums\Audience;
use App\Enums\MediaKind;
use App\Enums\MediaStatus;
use App\Models\Media;
use App\Models\Memorial;
use App\Support\MediaStore;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * A ready photo kept on our own disk. States give an upload in progress.
 *
 * @extends Factory<Media>
 */
class MediaFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $base = 'memorials/0/'.Str::random(32);

        return [
            'memorial_id' => Memorial::factory(),
            'kind' => MediaKind::Photo,
            'status' => MediaStatus::Ready,
            'audience' => Audience::Everyone,
            'disk' => MediaStore::LOCAL,
            'path' => $base.'.webp',
            'thumb_path' => $base.'-s.webp',
            'width' => 1600,
            'height' => 1200,
            'size_bytes' => 250_000,
        ];
    }

    /** The browser has the address but has not said the file is there. */
    public function uploading(): static
    {
        return $this->state([
            'status' => MediaStatus::Uploading,
            'upload_path' => 'uploads/0/'.Str::random(40),
            'path' => null,
            'thumb_path' => null,
            'width' => null,
            'height' => null,
            'size_bytes' => null,
        ]);
    }

    /** The file is there and waits for the queued job. */
    public function processing(): static
    {
        return $this->uploading()->state(['status' => MediaStatus::Processing]);
    }
}
