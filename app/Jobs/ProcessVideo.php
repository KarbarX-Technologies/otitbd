<?php

namespace App\Jobs;

use App\Models\Media;
use App\Support\MediaLimits;
use App\Support\Photo;
use App\Support\Video;

/**
 * Turn one uploaded video into what the page shows: a 720p MP4 that starts playing quickly,
 * and a WebP poster from its first second. A video longer than the page limit is refused.
 * Runs on its own queue ("video", see config/queue.php) so a long video never holds up the
 * sign-in SMS, and no second worker picks it up while it is still converting.
 */
class ProcessVideo extends ProcessMedia
{
    public int $timeout = Video::CONVERT_TIMEOUT + 100;

    /** The poster's longer side: as wide as the page shows a video. */
    public const POSTER_SIDE = 960;

    /** Queue a video on the long-running connection that matches the site's queue. */
    public static function queueFor(int $mediaId): void
    {
        $default = (string) config('queue.default');
        $connection = config("queue.connections.$default-long") === null ? $default : "$default-long";

        static::dispatch($mediaId)->onConnection($connection)->onQueue('video');
    }

    protected function convert(Media $media, string $work, string $base): array|string
    {
        $maxSeconds = MediaLimits::videoMaxSeconds();
        $seconds = Video::seconds($work);

        // A second over is rounding; anything longer is the owner's to trim.
        if ($seconds !== null && $seconds > $maxSeconds + 1) {
            return Media::ERROR_TOO_LONG;
        }

        $clip = $work.'.mp4';
        $still = $work.'.jpg';

        try {
            if (! Video::convert($work, $clip, $maxSeconds)) {
                return Media::ERROR_UNREADABLE;
            }

            // Some recordings carry no length; the converted clip always does.
            $seconds ??= Video::seconds($clip);
            if ($seconds === null) {
                return Media::ERROR_UNREADABLE;
            }

            $image = Video::still($clip, $still, min(1.0, $seconds / 2)) ? Photo::load($still) : false;
            if ($image === false) {
                return Media::ERROR_UNREADABLE;
            }

            $poster = Photo::webp($image, self::POSTER_SIDE, 75);
            unset($image);
            [$width, $height] = (array) getimagesize($still) + [0, 0];

            $stream = fopen($clip, 'rb');
            if ($stream === false) {
                return Media::ERROR_UNREADABLE;
            }

            $size = (int) filesize($clip);
            $files = $this->store($media, $base, [
                'path' => ['.mp4', $stream, 'video/mp4'],
                'thumb_path' => ['-poster.webp', $poster['bytes'], 'image/webp'],
            ]);
            if (is_resource($stream)) {
                fclose($stream);
            }

            return is_string($files) ? $files : $files + [
                'width' => (int) $width,
                'height' => (int) $height,
                'duration_seconds' => (int) max(1, round(min($seconds, $maxSeconds))),
                'size_bytes' => $size + strlen($poster['bytes']),
            ];
        } finally {
            @unlink($clip);
            @unlink($still);
        }
    }
}
