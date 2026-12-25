<?php

namespace App\Jobs;

use App\Enums\MediaStatus;
use App\Models\Media;
use App\Models\PersonPhoto;
use App\Support\MediaStore;
use App\Support\Photo;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Turn the uploaded photo of someone in a family tree into one small WebP, upright, with EXIF
 * (and so any location) gone. It then takes the place of the one before. Tried once, like
 * ProcessMedia: a file that could not be read would fail again.
 */
class ProcessPersonPhoto implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 60;

    public function __construct(public int $photoId) {}

    public function handle(): void
    {
        $photo = PersonPhoto::query()->find($this->photoId);
        if ($photo === null || $photo->status !== MediaStatus::Processing || $photo->upload_path === null) {
            return;
        }

        $uploads = MediaStore::uploads($photo->disk);
        $work = (string) tempnam(sys_get_temp_dir(), 'otitbd-person-');

        try {
            file_put_contents($work, (string) $uploads->get($photo->upload_path));
            $image = Photo::load($work);
            if ($image === false) {
                $this->fail($photo->id, Media::ERROR_UNREADABLE);

                return;
            }

            $this->keep($photo, Photo::webp($image, Photo::THUMB_SIDE)['bytes']);
        } finally {
            @unlink($work);
            $uploads->delete($photo->upload_path);
        }
    }

    /** Called by the queue when the job broke or ran out of time. */
    public function failed(?Throwable $exception): void
    {
        $photo = PersonPhoto::query()->find($this->photoId);
        if ($photo !== null) {
            $this->fail($photo->id, Media::ERROR_UNREADABLE);
            if ($photo->upload_path !== null) {
                MediaStore::uploads($photo->disk)->delete($photo->upload_path);
            }
        }
    }

    /** Save the file and let it take its place, unless the photo was removed meanwhile. */
    private function keep(PersonPhoto $photo, string $bytes): void
    {
        $files = MediaStore::files($photo->disk);
        $path = 'people/'.Str::random(32).'.webp';

        try {
            $files->put($path, $bytes, ['CacheControl' => ProcessMedia::CACHE, 'ContentType' => 'image/webp']);
        } catch (Throwable $e) {
            report($e);
            $this->fail($photo->id, Media::ERROR_NOT_STORED);

            return;
        }

        $kept = DB::transaction(function () use ($photo, $path, $bytes): bool {
            $fresh = PersonPhoto::query()->lockForUpdate()->find($photo->id);
            if ($fresh === null || $fresh->status !== MediaStatus::Processing) {
                return false;
            }

            return $fresh->update(['status' => MediaStatus::Ready, 'error' => null, 'upload_path' => null, 'path' => $path, 'size_bytes' => strlen($bytes)]);
        });

        if (! $kept) {
            $files->delete($path);

            return;
        }

        // One still being sent is left alone: pruning takes it if it never arrives.
        PersonPhoto::query()->where('person_id', $photo->person_id)->where('id', '<', $photo->id)
            ->where('status', '!=', MediaStatus::Uploading)->get()->each(fn (PersonPhoto $old) => $old->delete());
    }

    private function fail(int $id, string $reason): void
    {
        PersonPhoto::query()->whereKey($id)->where('status', MediaStatus::Processing)
            ->update(['status' => MediaStatus::Failed, 'error' => $reason, 'upload_path' => null]);
    }
}
