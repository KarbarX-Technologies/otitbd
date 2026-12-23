<?php

use App\Enums\MediaKind;
use App\Enums\MediaStatus;
use App\Jobs\ProcessPhoto;
use App\Jobs\RenameMemorialMedia;
use App\Models\Media;
use App\Models\Memorial;
use App\Support\NotableSection;
use Database\Seeders\NotablePeopleSeeder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

use function Pest\Laravel\artisan;
use function Pest\Laravel\get;
use function Pest\Laravel\seed;

/** @return list<array<string, mixed>> */
function peopleWithPhotos(): array
{
    /** @var list<array<string, mixed>> $people */
    $people = require database_path('data/notable_people.php');

    return array_values(array_filter($people, fn (array $person): bool => $person['photo'] !== null));
}

beforeEach(function () {
    Storage::fake('public');
    Storage::fake('local');
});

describe('the portrait', function () {
    it('is the first ready photo, on the page and in its card', function () {
        $memorial = Memorial::factory()->create(['name_bn' => 'ছবির মানুষ']);
        Media::factory()->create(['memorial_id' => $memorial->id, 'position' => 2]);
        $first = Media::factory()->create(['memorial_id' => $memorial->id, 'position' => 1]);
        Media::factory()->create(['memorial_id' => $memorial->id, 'position' => 0, 'status' => MediaStatus::Processing]);

        get(route('memorials.show', $memorial))->assertOk()->assertSee('src="'.$first->url().'"', false);
        get(route('home'))->assertOk()->assertSee('src="'.$first->thumbUrl().'"', false);
    });

    it('stays the placeholder without a photo, or with a video only', function () {
        $memorial = Memorial::factory()->create();
        Media::factory()->create(['memorial_id' => $memorial->id, 'kind' => MediaKind::Video]);

        expect($memorial->portrait)->toBeNull();
        get(route('memorials.show', $memorial))->assertOk()->assertSee('<svg viewBox="0 0 120 150" aria-hidden="true" class="arch-photo', false);
    });

    it('never puts a family-only page\'s photo on a public page', function () {
        $hidden = Memorial::factory()->familyOnly()->create();
        $photo = Media::factory()->create(['memorial_id' => $hidden->id]);

        get(route('home'))->assertOk()->assertDontSee((string) $photo->thumbUrl(), false);
    });

    it('shows the credit with a link to where the photo came from', function () {
        $memorial = Memorial::factory()->create();
        Media::factory()->create([
            'memorial_id' => $memorial->id,
            'credit' => 'অজ্ঞাত · Public domain',
            'credit_url' => 'https://commons.wikimedia.org/wiki/File:Nazrul.jpg',
        ]);

        get(route('memorials.show', $memorial))->assertOk()
            ->assertSeeText('ছবি: অজ্ঞাত · Public domain')
            ->assertSee('href="https://commons.wikimedia.org/wiki/File:Nazrul.jpg"', false);
    });
});

describe('the বরেণ্য photos command', function () {
    beforeEach(function () {
        Queue::fake();
        seed(NotablePeopleSeeder::class);
    });

    it('fetches each free portrait with its credit and sends it through the photo job', function () {
        Http::fake(['commons.wikimedia.org/*' => Http::response('jpeg-bytes', 200, ['Content-Type' => 'image/jpeg'])]);
        $withPhoto = collect(peopleWithPhotos());

        artisan('otitbd:notable-photos')->assertSuccessful();

        $nazrul = Memorial::query()->where('slug', 'kazi-nazrul-islam')->sole();
        $media = $nazrul->media()->sole();
        expect($media->status)->toBe(MediaStatus::Processing)
            ->and($media->credit)->toBe('অজ্ঞাত · Public domain')
            ->and($media->credit_url)->toBe('https://commons.wikimedia.org/wiki/File:Nazrul.jpg')
            ->and(Storage::disk('local')->get((string) $media->upload_path))->toBe('jpeg-bytes');

        expect(Media::count())->toBe($withPhoto->count());
        Queue::assertPushed(ProcessPhoto::class, $withPhoto->count());
        Http::assertSent(fn ($request) => $request->hasHeader('User-Agent', 'OtitBD/1.0 (https://otitbd.com)'));
        expect(Memorial::query()->where('slug', 'sufia-kamal')->sole()->media()->exists())->toBeFalse();
    });

    it('leaves a page that already has a photo alone when run again', function () {
        Http::fake(['commons.wikimedia.org/*' => Http::response('jpeg-bytes', 200, ['Content-Type' => 'image/jpeg'])]);
        artisan('otitbd:notable-photos')->assertSuccessful();
        $count = Media::count();

        artisan('otitbd:notable-photos')->assertSuccessful();

        expect(Media::count())->toBe($count);
    });

    it('skips a portrait Commons does not return, and goes on', function () {
        Http::fake(['*' => Http::response('not found', 404)]);

        artisan('otitbd:notable-photos')->assertSuccessful();

        expect(Media::count())->toBe(0);
    });
});

it('renames the বরেণ্য photos when the switch is turned off', function () {
    Queue::fake();
    NotableSection::setEnabled(true);
    $poet = Memorial::factory()->notable()->create();
    Media::factory()->create(['memorial_id' => $poet->id]);
    Memorial::factory()->notable()->create();

    NotableSection::setEnabled(false);

    Queue::assertPushed(RenameMemorialMedia::class, 1);
    Queue::assertPushed(RenameMemorialMedia::class, fn (RenameMemorialMedia $job) => $job->memorialId === $poet->id);
});
