<?php

namespace App\Jobs;

use App\Enums\Audience;
use App\Enums\MediaKind;
use App\Enums\MediaStatus;
use App\Models\Media;
use App\Models\Person;
use App\Models\PersonPhoto;
use App\Models\User;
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
 *
 * For someone who has died and has only a name ($startsPage) it first makes sure that the photo
 * can be read, then starts their family-only page and hands the upload on to be its portrait.
 */
class ProcessPersonPhoto implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 60;

    public function __construct(public int $photoId, public bool $startsPage = false) {}

    public function handle(): void
    {
        $photo = PersonPhoto::query()->find($this->photoId);
        if ($photo === null || $photo->status !== MediaStatus::Processing || $photo->upload_path === null) {
            return;
        }

        $uploads = MediaStore::uploads($photo->disk);
        $work = (string) tempnam(sys_get_temp_dir(), 'otitbd-person-');
        $portrait = null;

        try {
            file_put_contents($work, (string) $uploads->get($photo->upload_path));
            $image = Photo::load($work);
            if ($image === false) {
                $this->fail($photo->id, Media::ERROR_UNREADABLE);

                return;
            }

            $portrait = $this->keep($photo, Photo::webp($image, Photo::THUMB_SIDE)['bytes']);
        } finally {
            @unlink($work);
            if ($portrait === null) {
                $uploads->delete($photo->upload_path);
            }
        }

        if ($portrait !== null) {
            ProcessPhoto::dispatch($portrait->id);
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

    /**
     * Save the file and let it take its place, unless the photo was removed meanwhile.
     *
     * @return Media|null the portrait of the page it started, which now has the upload
     */
    private function keep(PersonPhoto $photo, string $bytes): ?Media
    {
        $files = MediaStore::files($photo->disk);
        $path = 'people/'.Str::random(32).'.webp';

        try {
            $files->put($path, $bytes, ['CacheControl' => ProcessMedia::CACHE, 'ContentType' => 'image/webp']);
        } catch (Throwable $e) {
            report($e);
            $this->fail($photo->id, Media::ERROR_NOT_STORED);

            return null;
        }

        $portrait = null;
        $kept = DB::transaction(function () use ($photo, $path, $bytes, &$portrait): bool {
            $fresh = PersonPhoto::query()->lockForUpdate()->find($photo->id);
            if ($fresh === null || $fresh->status !== MediaStatus::Processing) {
                return false;
            }
            if ($this->startsPage && ($portrait = $this->startPage($fresh)) === null) {
                $fresh->delete();

                return false;
            }

            return $fresh->update(['status' => MediaStatus::Ready, 'error' => null, 'upload_path' => null, 'path' => $path, 'size_bytes' => strlen($bytes)]);
        });

        if (! $kept) {
            $files->delete($path);

            return null;
        }

        // One still being sent is left alone: pruning takes it if it never arrives.
        PersonPhoto::query()->where('person_id', $photo->person_id)->where('id', '<', $photo->id)
            ->where('status', '!=', MediaStatus::Uploading)->get()->each(fn (PersonPhoto $old) => $old->delete());

        return $portrait;
    }

    /** Null when the sender may not start one any more, also because someone else just did. */
    private function startPage(PersonPhoto $photo): ?Media
    {
        $person = Person::query()->lockForUpdate()->find($photo->person_id);
        $sender = User::query()->find($photo->uploaded_by);
        if ($person === null || $sender === null || $sender->cannot('makePage', $person)) {
            return null;
        }

        return $person->startPage($sender)->media()->create([
            'uploaded_by' => $sender->id,
            'kind' => MediaKind::Photo,
            'status' => MediaStatus::Processing,
            'audience' => Audience::Everyone,
            'disk' => $photo->disk,
            'upload_path' => $photo->upload_path,
            'position' => 1,
        ]);
    }

    private function fail(int $id, string $reason): void
    {
        PersonPhoto::query()->whereKey($id)->where('status', MediaStatus::Processing)
            ->update(['status' => MediaStatus::Failed, 'error' => $reason, 'upload_path' => null]);
    }
}
