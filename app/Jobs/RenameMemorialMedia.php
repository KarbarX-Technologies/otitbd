<?php

namespace App\Jobs;

use App\Enums\Audience;
use App\Models\Media;
use App\Models\Memorial;
use App\Support\MediaStore;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Str;
use Throwable;

/**
 * A page left public view: give every one of its files a new random name, so links anyone
 * saved while it was public stop working (copies at the edge expire within the hour the files
 * are cached for). With a media id: one photo or video that is no longer for everyone. A file that cannot be moved keeps its name and is reported; the rest go on.
 */
class RenameMemorialMedia implements ShouldQueue
{
    use Queueable;

    /** Moving a long video is a copy inside R2; give it time. */
    public int $timeout = 600;

    public function __construct(public int $memorialId, public ?int $mediaId = null) {}

    public function handle(): void
    {
        if ($this->mediaId !== null) {
            $media = Media::query()->find($this->mediaId);
            // For everyone again before this ran: the old name may stay.
            if ($media !== null && $media->path !== null && $media->audience !== Audience::Everyone) {
                $this->rename($media);
            }

            return;
        }

        $memorial = Memorial::query()->find($this->memorialId);

        // Public again before this ran: the old names may stay.
        if ($memorial === null || $memorial->isPubliclyListed()) {
            return;
        }

        $memorial->media()->whereNotNull('path')->each(function (Media $media): void {
            $this->rename($media);
        });
    }

    private function rename(Media $media): void
    {
        $disk = MediaStore::files($media->disk);
        $base = 'memorials/'.$media->memorial_id.'/'.Str::random(32);
        $moved = [];

        try {
            foreach (['path', 'thumb_path'] as $column) {
                $old = $media->{$column};
                if ($old === null) {
                    continue;
                }

                // The random part is the first 32 letters of the name; keep the ending (".webp", "-s.webp", ".mp4").
                $new = $base.substr(basename($old), 32);
                $disk->move($old, $new);
                $moved[$column] = $new;
            }
        } catch (Throwable $e) {
            report($e);
        }

        if ($moved !== []) {
            $media->update($moved);
        }
    }
}
