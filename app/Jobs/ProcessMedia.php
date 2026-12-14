<?php

namespace App\Jobs;

use App\Enums\MediaStatus;
use App\Models\Media;
use App\Support\MediaStore;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * The queued half of an upload: copy the browser's file to the server, convert it (in the
 * photo or video job), keep the results and remove the upload either way. Tried once: a file
 * that could not be converted would fail again, so the owner is told and sends it again.
 */
abstract class ProcessMedia implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    /** Saved files change name when a page leaves public view, so they are cached briefly. */
    public const CACHE = 'public, max-age=3600';

    public function __construct(public int $mediaId) {}

    /**
     * Convert the local copy of the upload and save the results under $base.
     *
     * @return array<string, mixed>|string The row's new values, or why it failed (a Media::ERROR_*).
     */
    abstract protected function convert(Media $media, string $work, string $base): array|string;

    public function handle(): void
    {
        $media = Media::query()->find($this->mediaId);
        if ($media === null || $media->status !== MediaStatus::Processing || $media->upload_path === null) {
            return;
        }

        $uploads = MediaStore::uploads($media->disk);
        $work = (string) tempnam(sys_get_temp_dir(), 'otitbd-media-');

        try {
            if (! $this->download($media, $work)) {
                $this->fail($media->id, Media::ERROR_MISSING);

                return;
            }

            $result = $this->convert($media, $work, 'memorials/'.$media->memorial_id.'/'.Str::random(32));

            if (is_string($result)) {
                $this->fail($media->id, $result);

                return;
            }

            $this->finish($media, $result);
        } finally {
            @unlink($work);
            $uploads->delete($media->upload_path);
        }
    }

    /** Called by the queue when the job broke or ran out of time. */
    public function failed(?Throwable $exception): void
    {
        $media = Media::query()->find($this->mediaId);
        if ($media === null) {
            return;
        }

        $this->fail($media->id, Media::ERROR_UNREADABLE);
        if ($media->upload_path !== null) {
            MediaStore::uploads($media->disk)->delete($media->upload_path);
        }
    }

    /**
     * Save converted files; on any storage error, what was saved is removed again.
     *
     * @param  array<string, array{0: string, 1: string|resource, 2: string}>  $files  Column => [name ending, contents, content type].
     * @return array<string, string>|string Column => path, or Media::ERROR_NOT_STORED.
     */
    protected function store(Media $media, string $base, array $files): array|string
    {
        $disk = MediaStore::files($media->disk);
        $saved = [];

        try {
            foreach ($files as $column => [$path, $contents, $type]) {
                $disk->put($base.$path, $contents, ['CacheControl' => self::CACHE, 'ContentType' => $type]);
                $saved[$column] = $base.$path;
            }
        } catch (Throwable $e) {
            report($e);
            $disk->delete(array_values($saved));

            return Media::ERROR_NOT_STORED;
        }

        return $saved;
    }

    private function download(Media $media, string $work): bool
    {
        $stream = MediaStore::uploads($media->disk)->readStream((string) $media->upload_path);
        $out = fopen($work, 'wb');
        if ($stream === null || $out === false) {
            return false;
        }

        $copied = stream_copy_to_stream($stream, $out);
        fclose($out);
        fclose($stream);

        return $copied > 0;
    }

    /**
     * The file takes its place, unless the owner deleted it meanwhile.
     *
     * @param  array<string, mixed>  $values
     */
    private function finish(Media $media, array $values): void
    {
        $saved = DB::transaction(function () use ($media, $values): bool {
            $fresh = Media::query()->lockForUpdate()->find($media->id);
            if ($fresh === null || $fresh->status !== MediaStatus::Processing) {
                return false;
            }

            $fresh->update($values + ['status' => MediaStatus::Ready, 'error' => null, 'upload_path' => null]);

            return true;
        });

        if (! $saved) {
            MediaStore::files($media->disk)->delete(array_values(array_filter([$values['path'] ?? null, $values['thumb_path'] ?? null], 'is_string')));
        }
    }

    private function fail(int $id, string $reason): void
    {
        Media::query()->whereKey($id)->where('status', MediaStatus::Processing)
            ->update(['status' => MediaStatus::Failed, 'error' => $reason]);
    }
}
