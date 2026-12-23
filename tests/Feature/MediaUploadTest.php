<?php

use App\Enums\MediaStatus;
use App\Jobs\ProcessPhoto;
use App\Livewire\MediaManager;
use App\Models\Media;
use App\Models\Memorial;
use App\Models\User;
use App\Support\MediaLimits;
use App\Support\MediaStore;
use App\Support\R2;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\travel;

/** Fake disks that hand out upload addresses, as R2 and the local disk do on a real site. */
function fakeMediaDisks(): void
{
    foreach (['local', 'public'] as $name) {
        Storage::fake($name)->buildTemporaryUploadUrlsUsing(
            fn (string $path): array => ['url' => 'https://upload.test/'.$path, 'headers' => []],
        );
    }
}

function ownedMemorial(): Memorial
{
    $owner = User::factory()->create();
    actingAs($owner);

    return Memorial::factory()->familyOnly()->create(['owner_id' => $owner->id]);
}

/** JPEG bytes of a plain image, with an EXIF block holding a made-up location when asked. */
function jpegBytes(int $width, int $height, bool $withExif = false): string
{
    $image = imagecreatetruecolor($width, $height);
    imagefill($image, 0, 0, (int) imagecolorallocate($image, 120, 150, 120));
    ob_start();
    imagejpeg($image, null, 90);
    $jpeg = (string) ob_get_clean();

    if (! $withExif) {
        return $jpeg;
    }

    $payload = "Exif\0\0".'GPS 23.8103N 90.4125E SECRET-PLACE';

    return substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($payload) + 2).$payload.substr($jpeg, 2);
}

/** An upload waiting for the job, with its file on the private disk. */
function processingPhoto(Memorial $memorial, string $bytes): Media
{
    $media = Media::factory()->processing()->create(['memorial_id' => $memorial->id]);
    Storage::disk('local')->put((string) $media->upload_path, $bytes);

    return $media;
}

beforeEach(fn () => fakeMediaDisks());

it('gives the owner an upload address and keeps the file off the page until it is converted', function () {
    $memorial = ownedMemorial();

    Livewire::test(MediaManager::class, ['memorial' => $memorial])->call('start', 'photo', 300_000, 'image/jpeg');

    $media = Media::query()->sole();
    expect($media->status)->toBe(MediaStatus::Uploading)
        ->and($media->disk)->toBe(MediaStore::LOCAL)
        ->and($media->upload_path)->toStartWith('uploads/'.$memorial->id.'/')
        ->and($media->path)->toBeNull();
});

it('returns the signed address to the browser', function () {
    $memorial = ownedMemorial();

    $component = new MediaManager;
    $component->mount($memorial);
    $answer = $component->start('photo', 300_000, 'image/jpeg');

    expect($answer['url'] ?? '')->toStartWith('https://upload.test/uploads/'.$memorial->id.'/')
        ->and($answer['id'] ?? null)->toBe(Media::query()->sole()->id);
});

it('sends uploads to R2 once it is set up', function () {
    R2::fake();
    R2::media()?->buildTemporaryUploadUrlsUsing(fn (string $path): array => ['url' => 'https://r2.test/'.$path, 'headers' => []]);
    $memorial = ownedMemorial();

    $component = new MediaManager;
    $component->mount($memorial);
    $answer = $component->start('photo', 300_000, 'image/jpeg');

    expect($answer['url'] ?? '')->toStartWith('https://r2.test/uploads/')
        ->and(Media::query()->sole()->disk)->toBe(MediaStore::R2);
});

it('offers no uploads on the live site until R2 is set up', function () {
    $memorial = ownedMemorial();
    app()->detectEnvironment(fn () => 'production');

    $component = new MediaManager;
    $component->mount($memorial);

    expect($component->start('photo', 300_000, 'image/jpeg'))->toBe(['error' => __('media.unavailable')])
        ->and(Media::query()->count())->toBe(0);
});

it('refuses files that are not photos, too big, or past the page limit', function () {
    $memorial = ownedMemorial();
    MediaLimits::save(['photo_max_mb' => 1, 'photos_per_page' => 1]);

    $component = new MediaManager;
    $component->mount($memorial);

    expect($component->start('photo', 1000, 'application/pdf'))->toHaveKey('error')
        ->and($component->start('photo', 1024 * 1024 + 1, 'image/jpeg'))->toHaveKey('error')
        ->and($component->start('photo', 1000, 'image/jpeg'))->toHaveKey('url')
        ->and($component->start('photo', 1000, 'image/jpeg'))->toBe(['error' => __('media.too_many', ['count' => 1])])
        ->and(Media::query()->count())->toBe(1);
});

it('lets nobody but the owner manage the photos', function () {
    $memorial = Memorial::factory()->create(['owner_id' => User::factory()->create()->id]);
    actingAs(User::factory()->create());

    Livewire::test(MediaManager::class, ['memorial' => $memorial])->assertForbidden();
});

it('will not touch a photo of another page', function () {
    $other = Media::factory()->create();
    Storage::disk('public')->put((string) $other->path, 'x');
    $memorial = ownedMemorial();

    Livewire::test(MediaManager::class, ['memorial' => $memorial])
        ->call('remove', $other->id)
        ->call('finish', $other->id);

    expect(Media::query()->find($other->id))->not->toBeNull();
    Storage::disk('public')->assertExists((string) $other->path);
});

it('queues the conversion once the file has arrived', function () {
    Queue::fake();
    $memorial = ownedMemorial();
    $media = Media::factory()->uploading()->create(['memorial_id' => $memorial->id]);
    Storage::disk('local')->put((string) $media->upload_path, jpegBytes(40, 30));

    Livewire::test(MediaManager::class, ['memorial' => $memorial])->call('finish', $media->id);

    expect($media->fresh()?->status)->toBe(MediaStatus::Processing);
    Queue::assertPushed(ProcessPhoto::class, fn (ProcessPhoto $job): bool => $job->mediaId === $media->id);
});

it('checks the real size of the sent file, since the address cannot limit it', function () {
    Queue::fake();
    $memorial = ownedMemorial();
    MediaLimits::save(['photo_max_mb' => 1]);
    $media = Media::factory()->uploading()->create(['memorial_id' => $memorial->id]);
    $upload = (string) $media->upload_path;
    Storage::disk('local')->put($upload, str_repeat('x', 1024 * 1024 + 1));

    Livewire::test(MediaManager::class, ['memorial' => $memorial])->call('finish', $media->id);

    expect($media->fresh()?->status)->toBe(MediaStatus::Failed)
        ->and($media->fresh()?->error)->toBe(Media::ERROR_TOO_BIG);
    Storage::disk('local')->assertMissing($upload);
    Queue::assertNothingPushed();
});

it('marks an upload that never arrived', function () {
    Queue::fake();
    $memorial = ownedMemorial();
    $media = Media::factory()->uploading()->create(['memorial_id' => $memorial->id]);

    Livewire::test(MediaManager::class, ['memorial' => $memorial])->call('finish', $media->id);

    expect($media->fresh()?->error)->toBe(Media::ERROR_MISSING);
    Queue::assertNothingPushed();
});

it('converts a photo to WebP at 1600 and 480 pixels and removes the upload', function () {
    $memorial = ownedMemorial();
    $media = processingPhoto($memorial, jpegBytes(2000, 1000));
    $upload = (string) $media->upload_path;

    (new ProcessPhoto($media->id))->handle();

    $media->refresh();
    expect($media->status)->toBe(MediaStatus::Ready)
        ->and([$media->width, $media->height])->toBe([1600, 800])
        ->and($media->upload_path)->toBeNull()
        ->and($media->path)->toStartWith('memorials/'.$memorial->id.'/')
        ->and($media->size_bytes)->toBeGreaterThan(0);

    $public = Storage::disk('public');
    expect(getimagesizefromstring((string) $public->get((string) $media->path)))->toMatchArray([0 => 1600, 1 => 800, 'mime' => 'image/webp'])
        ->and(getimagesizefromstring((string) $public->get((string) $media->thumb_path)))->toMatchArray([0 => 480, 1 => 240]);
    Storage::disk('local')->assertMissing($upload);
});

it('keeps no EXIF, so a phone location never reaches the page', function () {
    $memorial = ownedMemorial();
    $bytes = jpegBytes(100, 80, withExif: true);
    expect($bytes)->toContain('SECRET-PLACE');
    $media = processingPhoto($memorial, $bytes);

    (new ProcessPhoto($media->id))->handle();

    $media->refresh();
    $public = Storage::disk('public');
    expect(str_contains((string) $public->get((string) $media->path), 'SECRET-PLACE'))->toBeFalse()
        ->and(str_contains((string) $public->get((string) $media->thumb_path), 'SECRET-PLACE'))->toBeFalse();
});

it('marks a file that is not a photo as unreadable', function () {
    $memorial = ownedMemorial();
    $media = processingPhoto($memorial, '%PDF-1.4 not a photo');

    (new ProcessPhoto($media->id))->handle();

    expect($media->fresh()?->status)->toBe(MediaStatus::Failed)
        ->and($media->fresh()?->error)->toBe(Media::ERROR_UNREADABLE);
    Storage::disk('local')->assertMissing((string) $media->upload_path);
});

it('keeps nothing when the owner deleted the photo while it was converting', function () {
    $memorial = ownedMemorial();
    $media = processingPhoto($memorial, jpegBytes(50, 50));
    $job = new ProcessPhoto($media->id);
    $media->delete();

    $job->handle();

    expect(Storage::disk('public')->allFiles())->toBe([])
        ->and(Storage::disk('local')->allFiles())->toBe([]);
});

it('deletes the files with the photo, and with the page', function () {
    $memorial = ownedMemorial();
    [$first, $second] = Media::factory()->count(2)->create(['memorial_id' => $memorial->id]);
    $public = Storage::disk('public');
    foreach ([$first, $second] as $media) {
        $public->put((string) $media->path, 'x');
        $public->put((string) $media->thumb_path, 'x');
    }

    Livewire::test(MediaManager::class, ['memorial' => $memorial])->call('remove', $first->id);

    $public->assertMissing([(string) $first->path, (string) $first->thumb_path]);
    $public->assertExists((string) $second->path);

    $memorial->delete();

    expect($public->allFiles())->toBe([])
        ->and(Media::query()->count())->toBe(0);
});

it('prunes uploads that were never finished, with their files', function () {
    $memorial = ownedMemorial();
    $old = Media::factory()->uploading()->create(['memorial_id' => $memorial->id]);
    Storage::disk('local')->put((string) $old->upload_path, 'x');
    travel(2)->days();
    $fresh = Media::factory()->uploading()->create(['memorial_id' => $memorial->id]);
    $ready = Media::factory()->create(['memorial_id' => $memorial->id]);

    Artisan::call('model:prune', ['--model' => [Media::class]]);

    expect(Media::query()->pluck('id')->sort()->values()->all())->toBe([$fresh->id, $ready->id]);
    Storage::disk('local')->assertMissing((string) $old->upload_path);
});

it('saves a short caption', function () {
    $memorial = ownedMemorial();
    $media = Media::factory()->create(['memorial_id' => $memorial->id]);

    Livewire::test(MediaManager::class, ['memorial' => $memorial])
        ->set("captions.{$media->id}", '  বাবার সঙ্গে, ১৯৮০  ')
        ->call('saveCaption', $media->id)
        ->assertHasNoErrors()
        ->set("captions.{$media->id}", str_repeat('ক', 201))
        ->call('saveCaption', $media->id)
        ->assertHasErrors("captions.{$media->id}");

    expect($media->fresh()?->caption)->toBe('বাবার সঙ্গে, ১৯৮০');
});

it('shows the photo section on the owner\'s edit page only', function () {
    $memorial = ownedMemorial();

    get(route('memorials.edit', $memorial))->assertOk()->assertSee('id="media-heading"', false);
    get(route('memorials.create'))->assertOk()->assertDontSee('id="media-heading"', false);
});

describe('an admin', function () {
    it('can add a photo to a page nobody looks after', function () {
        $memorial = Memorial::factory()->familyOnly()->create();
        actingAs(User::factory()->create(['is_admin' => true]));

        get(route('admin.memorials.edit', $memorial))->assertOk()->assertSee('id="media-heading"', false);
        Livewire::test(MediaManager::class, ['memorial' => $memorial])->call('start', 'photo', 300_000, 'image/jpeg');

        expect($memorial->media()->sole()->status)->toBe(MediaStatus::Uploading);
    });

    it('cannot manage the photos of a family that has its own owner', function () {
        $memorial = Memorial::factory()->create(['owner_id' => User::factory()->create()->id]);
        actingAs(User::factory()->create(['is_admin' => true]));

        get(route('admin.memorials.edit', $memorial))->assertOk()->assertDontSee('id="media-heading"', false);
        Livewire::test(MediaManager::class, ['memorial' => $memorial])->assertForbidden();
    });

    it('loses access as soon as the page is given to a relative, who can manage the photos', function () {
        $memorial = Memorial::factory()->familyOnly()->create();
        $media = Media::factory()->create(['memorial_id' => $memorial->id]);
        actingAs(User::factory()->create(['is_admin' => true]));
        $open = Livewire::test(MediaManager::class, ['memorial' => $memorial]);

        $relative = User::factory()->create();
        $memorial->update(['owner_id' => $relative->id]);

        $open->call('remove', $media->id)->assertForbidden();
        expect($media->fresh())->not->toBeNull();

        actingAs($relative);
        Livewire::test(MediaManager::class, ['memorial' => $memorial])->call('remove', $media->id);
        expect($media->fresh())->toBeNull();
    });

    it('cannot upload to a বরেণ্য page, whose photos need a licence and credit', function () {
        $memorial = Memorial::factory()->notable()->create();
        actingAs(User::factory()->create(['is_admin' => true]));

        Livewire::test(MediaManager::class, ['memorial' => $memorial])->assertForbidden();
    });
});

it('refuses other signed-in people on a page nobody looks after', function () {
    $memorial = Memorial::factory()->create();
    actingAs(User::factory()->create());

    Livewire::test(MediaManager::class, ['memorial' => $memorial])->assertForbidden();
});
