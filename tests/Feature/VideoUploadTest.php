<?php

use App\Enums\MediaKind;
use App\Enums\MediaStatus;
use App\Jobs\ProcessVideo;
use App\Livewire\MediaManager;
use App\Models\Media;
use App\Models\Memorial;
use App\Models\User;
use App\Support\MediaLimits;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;

function fakeVideoDisks(): void
{
    foreach (['local', 'public'] as $name) {
        Storage::fake($name)->buildTemporaryUploadUrlsUsing(
            fn (string $path): array => ['url' => 'https://upload.test/'.$path, 'headers' => []],
        );
    }
}

function videoOwnerMemorial(): Memorial
{
    $owner = User::factory()->create();
    actingAs($owner);

    return Memorial::factory()->familyOnly()->create(['owner_id' => $owner->id]);
}

function videoManager(Memorial $memorial): MediaManager
{
    $component = new MediaManager;
    $component->mount($memorial);

    return $component;
}

/** A real clip made by ffmpeg: a test picture with sound, and a made-up location in its metadata. */
function videoClip(int $width, int $height, int $seconds): string
{
    $path = tempnam(sys_get_temp_dir(), 'otitbd-test-').'.mp4';
    Process::run([
        'ffmpeg', '-y', '-v', 'error',
        '-f', 'lavfi', '-i', "testsrc=size={$width}x{$height}:rate=15",
        '-f', 'lavfi', '-i', 'sine=frequency=440',
        '-t', (string) $seconds, '-c:v', 'libx264', '-preset', 'ultrafast', '-c:a', 'aac',
        '-metadata', 'location=+23.8103+090.4125/', '-metadata', 'title=SECRET-PLACE', $path,
    ])->throw();

    $bytes = (string) file_get_contents($path);
    unlink($path);

    return $bytes;
}

/** A video waiting for the job, with its file on the private disk. */
function processingVideo(Memorial $memorial, string $bytes): Media
{
    $media = Media::factory()->processing()->create(['memorial_id' => $memorial->id, 'kind' => MediaKind::Video]);
    Storage::disk('local')->put((string) $media->upload_path, $bytes);

    return $media;
}

beforeEach(fn () => fakeVideoDisks());

it('gives the owner an upload address for a video', function () {
    $memorial = videoOwnerMemorial();

    $answer = videoManager($memorial)->start('video', 500 * 1024 * 1024, 'video/quicktime');

    expect($answer)->toHaveKey('url')
        ->and(Media::query()->sole()->kind)->toBe(MediaKind::Video);
});

it('refuses videos of the wrong type, over the size limit, or past the page limit', function () {
    $memorial = videoOwnerMemorial();
    MediaLimits::save(['video_max_mb' => 10, 'videos_per_page' => 1]);
    $manager = videoManager($memorial);

    expect($manager->start('video', 1000, 'image/jpeg'))->toBe(['error' => __('media.bad_video')])
        ->and($manager->start('video', 10 * 1024 * 1024 + 1, 'video/mp4'))->toBe(['error' => __('media.video_too_big', ['mb' => 10])])
        ->and($manager->start('video', 1000, 'video/mp4'))->toHaveKey('url')
        ->and($manager->start('video', 1000, 'video/mp4'))->toBe(['error' => __('media.too_many_videos', ['count' => 1])])
        ->and($manager->start('photo', 1000, 'image/jpeg'))->toHaveKey('url')
        ->and($manager->start('audio', 1000, 'audio/mpeg'))->toHaveKey('error');
});

it('does not offer videos where ffmpeg is missing', function () {
    $memorial = videoOwnerMemorial();
    Cache::put('video.ffmpeg', false);

    expect(videoManager($memorial)->start('video', 1000, 'video/mp4'))->toBe(['error' => __('media.video_unavailable')])
        ->and(Media::query()->count())->toBe(0);
});

it('checks the real size of a sent video against the video limit', function () {
    Queue::fake();
    $memorial = videoOwnerMemorial();
    MediaLimits::save(['video_max_mb' => 1]);
    $media = Media::factory()->uploading()->create(['memorial_id' => $memorial->id, 'kind' => MediaKind::Video]);
    Storage::disk('local')->put((string) $media->upload_path, str_repeat('x', 1024 * 1024 + 1));

    Livewire::test(MediaManager::class, ['memorial' => $memorial])->call('finish', $media->id);

    expect($media->fresh()?->error)->toBe(Media::ERROR_TOO_BIG);
    Queue::assertNothingPushed();
});

it('converts videos on their own long-running queue, away from the sign-in SMS', function () {
    Queue::fake();
    config(['queue.default' => 'redis']);
    $memorial = videoOwnerMemorial();
    $media = Media::factory()->uploading()->create(['memorial_id' => $memorial->id, 'kind' => MediaKind::Video]);
    Storage::disk('local')->put((string) $media->upload_path, 'clip');

    Livewire::test(MediaManager::class, ['memorial' => $memorial])->call('finish', $media->id);

    Queue::assertPushedOn('video', ProcessVideo::class, fn (ProcessVideo $job): bool => $job->mediaId === $media->id && $job->connection === 'redis-long');
    expect(config('queue.connections.redis-long.retry_after'))->toBeGreaterThan((new ProcessVideo(1))->timeout);
});

it('converts a video to 720p MP4 with a poster, without its metadata, and removes the upload', function () {
    $memorial = videoOwnerMemorial();
    $bytes = videoClip(1920, 1080, 3);
    expect($bytes)->toContain('SECRET-PLACE');
    $media = processingVideo($memorial, $bytes);
    $upload = (string) $media->upload_path;

    (new ProcessVideo($media->id))->handle();

    $media->refresh();
    expect($media->status)->toBe(MediaStatus::Ready)
        ->and([$media->width, $media->height])->toBe([1280, 720])
        ->and($media->duration_seconds)->toBe(3)
        ->and($media->path)->toEndWith('.mp4')
        ->and($media->upload_path)->toBeNull();

    $public = Storage::disk('public');
    $clip = (string) $public->get((string) $media->path);
    expect(str_contains($clip, 'SECRET-PLACE'))->toBeFalse()
        ->and(str_contains($clip, '+23.8103'))->toBeFalse()
        ->and(getimagesizefromstring((string) $public->get((string) $media->thumb_path)))->toMatchArray([0 => 960, 1 => 540, 'mime' => 'image/webp']);
    Storage::disk('local')->assertMissing($upload);
});

it('keeps an upright video upright at 720 by 1280', function () {
    $memorial = videoOwnerMemorial();
    $media = processingVideo($memorial, videoClip(1080, 1920, 1));

    (new ProcessVideo($media->id))->handle();

    expect([$media->fresh()?->width, $media->fresh()?->height])->toBe([720, 1280]);
});

it('refuses a video longer than the limit', function () {
    $memorial = videoOwnerMemorial();
    MediaLimits::save(['video_max_minutes' => 1]);
    $media = processingVideo($memorial, videoClip(64, 64, 63));

    (new ProcessVideo($media->id))->handle();

    expect($media->fresh()?->status)->toBe(MediaStatus::Failed)
        ->and($media->fresh()?->error)->toBe(Media::ERROR_TOO_LONG)
        ->and(Storage::disk('public')->allFiles())->toBe([]);
    Storage::disk('local')->assertMissing((string) $media->upload_path);
});

it('marks a file that is not a video as unreadable', function () {
    $memorial = videoOwnerMemorial();
    $media = processingVideo($memorial, 'not a video at all');

    (new ProcessVideo($media->id))->handle();

    expect($media->fresh()?->error)->toBe(Media::ERROR_UNREADABLE);
});

it('shows the video limits and accepts videos on the edit page', function () {
    $memorial = videoOwnerMemorial();

    Livewire::test(MediaManager::class, ['memorial' => $memorial])
        ->assertSee('accept="image/*,video/*"', false)
        ->assertSee(__('media.pick'));
});
