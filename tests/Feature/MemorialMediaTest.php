<?php

use App\Enums\MediaKind;
use App\Enums\Visibility;
use App\Jobs\RenameMemorialMedia;
use App\Models\Media;
use App\Models\Memorial;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

use function Pest\Laravel\get;

beforeEach(fn () => Storage::fake('public'));

/**
 * A ready item with its files on the public disk.
 *
 * @param  array<string, mixed>  $attributes
 */
function shownMedia(Memorial $memorial, array $attributes = []): Media
{
    $media = Media::factory()->create(['memorial_id' => $memorial->id] + $attributes);
    Storage::disk('public')->put((string) $media->path, 'file');
    Storage::disk('public')->put((string) $media->thumb_path, 'thumb');

    return $media;
}

it('shows ready photos with their captions, small copies first', function () {
    $memorial = Memorial::factory()->create();
    $photo = shownMedia($memorial, ['caption' => 'বাবার সঙ্গে']);

    get(route('memorials.show', $memorial))->assertOk()
        ->assertSee($photo->thumbUrl())
        ->assertSee('href="'.$photo->url().'"', false)
        ->assertSee('loading="lazy"', false)
        ->assertSee('বাবার সঙ্গে');
});

it('loads a video only when it is tapped', function () {
    $memorial = Memorial::factory()->create();
    $video = shownMedia($memorial, ['kind' => MediaKind::Video, 'path' => 'memorials/1/'.str_repeat('a', 32).'.mp4', 'duration_seconds' => 90]);

    get(route('memorials.show', $memorial))->assertOk()
        ->assertSee('preload="none"', false)
        ->assertSee('poster="'.$video->thumbUrl().'"', false);
});

it('shows nothing that is still uploading, converting or failed', function () {
    $memorial = Memorial::factory()->create();
    $uploading = Media::factory()->uploading()->create(['memorial_id' => $memorial->id]);
    $failed = Media::factory()->create(['memorial_id' => $memorial->id, 'status' => 'failed', 'error' => 'unreadable']);

    get(route('memorials.show', $memorial))->assertOk()
        ->assertDontSee((string) $failed->thumb_path)
        ->assertDontSee((string) $uploading->upload_path)
        ->assertDontSee(__('memorial.media'));
});

it('never shows the files of a page the visitor may not open', function () {
    $family = Memorial::factory()->familyOnly()->create();
    $photo = shownMedia($family);
    $living = Memorial::factory()->living()->create();
    $livingPhoto = shownMedia($living);

    get(route('memorials.show', $family))->assertNotFound()->assertDontSee((string) $photo->thumb_path);
    get(route('memorials.show', $living))->assertNotFound()->assertDontSee((string) $livingPhoto->thumb_path);
});

it('renames the files when a page leaves public view', function () {
    $memorial = Memorial::factory()->create();
    $photo = shownMedia($memorial);
    [$oldPath, $oldThumb] = [(string) $photo->path, (string) $photo->thumb_path];

    $memorial->update(['visibility' => Visibility::Family]);

    $photo->refresh();
    expect($photo->path)->not->toBe($oldPath)
        ->and($photo->path)->toEndWith('.webp')
        ->and($photo->thumb_path)->toEndWith('-s.webp')
        ->and(substr(basename((string) $photo->path), 0, 32))->toBe(substr(basename((string) $photo->thumb_path), 0, 32));

    $public = Storage::disk('public');
    $public->assertMissing([$oldPath, $oldThumb]);
    $public->assertExists([(string) $photo->path, (string) $photo->thumb_path]);
    expect($public->get((string) $photo->path))->toBe('file');
});

it('renames the files when a living person\'s consent is withdrawn', function () {
    Queue::fake();
    $memorial = Memorial::factory()->living(consented: true)->create();

    $memorial->update(['living_consent_at' => null]);

    Queue::assertPushed(RenameMemorialMedia::class, fn (RenameMemorialMedia $job): bool => $job->memorialId === $memorial->id);
});

it('leaves the names alone when a page stays public or becomes public', function () {
    Queue::fake();
    $public = Memorial::factory()->create();
    $family = Memorial::factory()->familyOnly()->create();

    $public->update(['story' => 'নতুন গল্প']);
    $family->update(['visibility' => Visibility::Public]);

    Queue::assertNothingPushed();
});

it('keeps the names if the page is public again before the job runs', function () {
    $memorial = Memorial::factory()->create();
    $photo = shownMedia($memorial);
    $path = (string) $photo->path;

    (new RenameMemorialMedia($memorial->id))->handle();

    expect($photo->fresh()?->path)->toBe($path);
});
