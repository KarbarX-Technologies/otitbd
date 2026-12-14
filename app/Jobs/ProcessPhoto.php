<?php

namespace App\Jobs;

use App\Models\Media;
use App\Support\Photo;

/**
 * Turn one uploaded photo into what the page shows: WebP at 1600px and a 480px copy, upright,
 * with EXIF (and so any location) gone.
 */
class ProcessPhoto extends ProcessMedia
{
    public int $timeout = 60;

    protected function convert(Media $media, string $work, string $base): array|string
    {
        $image = Photo::load($work);
        if ($image === false) {
            return Media::ERROR_UNREADABLE;
        }

        $main = Photo::webp($image, Photo::SIDE);
        $thumb = Photo::webp($image, Photo::THUMB_SIDE, 72);
        unset($image);

        $files = $this->store($media, $base, [
            'path' => ['.webp', $main['bytes'], 'image/webp'],
            'thumb_path' => ['-s.webp', $thumb['bytes'], 'image/webp'],
        ]);

        return is_string($files) ? $files : $files + [
            'width' => $main['width'],
            'height' => $main['height'],
            'size_bytes' => strlen($main['bytes']) + strlen($thumb['bytes']),
        ];
    }
}
