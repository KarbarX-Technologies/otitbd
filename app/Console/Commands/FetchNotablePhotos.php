<?php

namespace App\Console\Commands;

use App\Enums\Audience;
use App\Enums\MediaKind;
use App\Enums\MediaStatus;
use App\Jobs\ProcessPhoto;
use App\Models\Memorial;
use App\Support\MediaStore;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Fetch the freely licensed portraits named in database/data/notable_people.php from Wikimedia
 * Commons and send each through the usual photo job (WebP, EXIF removed), with its credit.
 * A page that already has a photo is left alone, so it is safe to run again.
 */
#[Signature('otitbd:notable-photos')]
#[Description('Fetch the বরেণ্য portraits from Wikimedia Commons')]
class FetchNotablePhotos extends Command
{
    /** Wikimedia asks automated clients to name themselves. */
    public const USER_AGENT = 'OtitBD/1.0 (https://otitbd.com)';

    public function handle(): int
    {
        $store = MediaStore::current();
        if ($store === null) {
            $this->error('Photos cannot be stored: set up R2 first.');

            return self::FAILURE;
        }

        /** @var list<array{slug: string, photo: array{file: string, credit: string, url: string}|null}> $people */
        $people = require database_path('data/notable_people.php');
        $added = 0;

        foreach ($people as $person) {
            $memorial = Memorial::query()->where('slug', $person['slug'])->whereNotNull('notable_field')->first();
            if ($person['photo'] === null || $memorial === null
                || $memorial->media()->where('status', '!=', MediaStatus::Failed)->exists()) {
                continue;
            }

            if ($this->fetch($memorial, $person['photo'], $store)) {
                $added++;
            }
        }

        $this->info("Photos queued: $added");

        return self::SUCCESS;
    }

    /** @param  array{file: string, credit: string, url: string}  $photo */
    private function fetch(Memorial $memorial, array $photo, string $store): bool
    {
        try {
            $response = Http::withUserAgent(self::USER_AGENT)->timeout(60)
                ->get('https://commons.wikimedia.org/wiki/Special:FilePath/'.rawurlencode($photo['file']), ['width' => 1600]);
        } catch (Throwable $e) {
            report($e);
            $response = null;
        }

        if ($response === null || ! $response->successful() || ! str_starts_with((string) $response->header('Content-Type'), 'image/')) {
            $this->warn("Not fetched: {$memorial->slug}");

            return false;
        }

        $path = 'uploads/'.$memorial->id.'/'.Str::random(40);
        MediaStore::uploads($store)->put($path, $response->body());

        $media = $memorial->media()->create([
            'kind' => MediaKind::Photo,
            'status' => MediaStatus::Processing,
            'audience' => Audience::Everyone,
            'disk' => $store,
            'upload_path' => $path,
            'credit' => $photo['credit'],
            'credit_url' => $photo['url'],
            'position' => 0,
        ]);
        ProcessPhoto::dispatch($media->id);

        return true;
    }
}
