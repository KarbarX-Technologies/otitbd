<?php

namespace App\Jobs;

use App\Enums\MediaStatus;
use App\Models\Media;
use App\Support\MediaStore;
use App\Support\Photo;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Turn one uploaded photo into what the page shows: WebP at 1600px and a 480px copy, upright,
 * with EXIF (and so any location) gone. The upload is removed either way. Tried once: a photo
 * that cannot be read would fail again, so the owner is told and sends it again.
 */
class ProcessPhoto implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 60;

    /** Saved files change name when a page leaves public view, so they are cached briefly. */
    public const CACHE = 'public, max-age=3600';

    public function __construct(public int $mediaId) {}

    public function handle(): void
    {
        $media = Media::query()->find($this->mediaId);
        if ($media === null || $media->status !== MediaStatus::Processing || $media->upload_path === null) {
            return;
        }

        $uploads = MediaStore::uploads($media->disk);
        $work = tempnam(sys_get_temp_dir(), 'otitbd-photo-');

        try {
            $stream = $uploads->readStream($media->upload_path);
            if ($stream === null || $work === false) {
                $this->fail($media, Media::ERROR_MISSING);

                return;
            }

            $out = fopen($work, 'wb');
            stream_copy_to_stream($stream, $out);
            fclose($out);
            fclose($stream);

            $image = Photo::load($work);
            if ($image === false) {
                $this->fail($media, Media::ERROR_UNREADABLE);

                return;
            }

            $main = Photo::webp($image, Photo::SIDE);
            $thumb = Photo::webp($image, Photo::THUMB_SIDE, 72);
            unset($image);

            $base = 'memorials/'.$media->memorial_id.'/'.Str::random(32);
            $files = ['path' => $base.'.webp', 'thumb_path' => $base.'-s.webp'];
            $disk = MediaStore::files($media->disk);

            try {
                $disk->put($files['path'], $main['bytes'], ['CacheControl' => self::CACHE, 'ContentType' => 'image/webp']);
                $disk->put($files['thumb_path'], $thumb['bytes'], ['CacheControl' => self::CACHE, 'ContentType' => 'image/webp']);
            } catch (Throwable $e) {
                report($e);
                $disk->delete(array_values($files));
                $this->fail($media, Media::ERROR_NOT_STORED);

                return;
            }

            $this->finish($media->id, $files + [
                'width' => $main['width'],
                'height' => $main['height'],
                'size_bytes' => strlen($main['bytes']) + strlen($thumb['bytes']),
            ], array_values($files), $media->disk);
        } finally {
            if ($work !== false) {
                @unlink($work);
            }
            $uploads->delete($media->upload_path);
        }
    }

    /** Called by the queue when the job broke or ran out of time. */
    public function failed(?Throwable $exception): void
    {
        $media = Media::query()->find($this->mediaId);
        if ($media !== null) {
            $this->fail($media, Media::ERROR_UNREADABLE);
            if ($media->upload_path !== null) {
                MediaStore::uploads($media->disk)->delete($media->upload_path);
            }
        }
    }

    /**
     * The photo takes its place, unless the owner deleted it meanwhile.
     *
     * @param  array<string, mixed>  $values
     * @param  list<string>  $files
     */
    private function finish(int $id, array $values, array $files, string $store): void
    {
        $saved = DB::transaction(function () use ($id, $values): bool {
            $media = Media::query()->lockForUpdate()->find($id);
            if ($media === null || $media->status !== MediaStatus::Processing) {
                return false;
            }

            $media->update($values + ['status' => MediaStatus::Ready, 'error' => null, 'upload_path' => null]);

            return true;
        });

        if (! $saved) {
            MediaStore::files($store)->delete($files);
        }
    }

    private function fail(Media $media, string $reason): void
    {
        Media::query()->whereKey($media->id)->where('status', MediaStatus::Processing)
            ->update(['status' => MediaStatus::Failed, 'error' => $reason]);
    }
}
