<?php

namespace App\Livewire;

use App\Enums\MediaKind;
use App\Enums\MediaStatus;
use App\Jobs\ProcessPhoto;
use App\Models\Media;
use App\Models\Memorial;
use App\Support\MediaLimits;
use App\Support\MediaStore;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * The owner's photos on the edit page. The browser shrinks each photo, asks start() for a
 * short-lived upload address, sends the file straight to storage (R2), then calls finish().
 * The server never trusts the browser: the size is checked once the file is there, and the
 * file is decoded by content in the queued job.
 */
class MediaManager extends Component
{
    /** What the browser may send; GD decodes these. iPhone photos arrive as JPEG through the page. */
    public const PHOTO_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

    /** How long an upload address works. */
    public const UPLOAD_MINUTES = 15;

    #[Locked]
    public int $memorialId;

    /** @var array<int, string> Captions being edited, by media id. */
    public array $captions = [];

    public function mount(Memorial $memorial): void
    {
        Gate::authorize('update', $memorial);

        $this->memorialId = $memorial->id;
        $this->captions = $memorial->media()->pluck('caption', 'id')->map(fn (?string $c): string => (string) $c)->all();
    }

    /**
     * Make a row for one photo and give the browser an address to send it to.
     *
     * @return array{id?: int, url?: string, error?: string}
     */
    public function start(int $size, string $type): array
    {
        $memorial = $this->memorial();
        $store = MediaStore::current();

        if ($store === null) {
            return ['error' => __('media.unavailable')];
        }
        if (! in_array($type, self::PHOTO_TYPES, true)) {
            return ['error' => __('media.bad_type')];
        }
        if ($size < 1 || $size > MediaLimits::photoMaxBytes()) {
            return ['error' => __('media.too_big', ['mb' => MediaLimits::all()['photo_max_mb']])];
        }

        $count = $memorial->media()->where('kind', MediaKind::Photo)->where('status', '!=', MediaStatus::Failed)->count();
        if ($count >= MediaLimits::photosPerPage()) {
            return ['error' => __('media.too_many', ['count' => MediaLimits::photosPerPage()])];
        }

        $media = $memorial->media()->create([
            'uploaded_by' => Auth::id(),
            'kind' => MediaKind::Photo,
            'status' => MediaStatus::Uploading,
            'disk' => $store,
            'upload_path' => 'uploads/'.$memorial->id.'/'.Str::random(40),
            'position' => (int) $memorial->media()->max('position') + 1,
        ]);

        $upload = MediaStore::uploads($store)->temporaryUploadUrl(
            (string) $media->upload_path,
            now()->addMinutes(self::UPLOAD_MINUTES),
            ['ContentType' => $type],
        );

        return ['id' => $media->id, 'url' => $upload['url']];
    }

    /** The browser says the file is there: check it, then convert it in the background. */
    public function finish(int $id): void
    {
        $media = $this->ownMedia($id);
        if ($media === null || $media->status !== MediaStatus::Uploading || $media->upload_path === null) {
            return;
        }

        $uploads = MediaStore::uploads($media->disk);
        $size = $uploads->exists($media->upload_path) ? $uploads->size($media->upload_path) : 0;

        if ($size < 1 || $size > MediaLimits::photoMaxBytes()) {
            $uploads->delete($media->upload_path);
            $media->update([
                'status' => MediaStatus::Failed,
                'error' => $size < 1 ? Media::ERROR_MISSING : Media::ERROR_TOO_BIG,
                'upload_path' => null,
            ]);

            return;
        }

        $media->update(['status' => MediaStatus::Processing]);
        ProcessPhoto::dispatch($media->id);
    }

    /** Remove a photo, or an upload the browser gave up on. */
    public function remove(int $id): void
    {
        $this->ownMedia($id)?->delete();
        unset($this->captions[$id]);
    }

    public function saveCaption(int $id): void
    {
        $media = $this->ownMedia($id);
        if ($media === null) {
            return;
        }

        $this->validate(["captions.$id" => ['nullable', 'string', 'max:200']], [], ["captions.$id" => __('media.caption')]);

        $caption = trim((string) ($this->captions[$id] ?? ''));
        $media->update(['caption' => $caption === '' ? null : $caption]);
    }

    public function render(): View
    {
        $memorial = $this->memorial();
        $media = $memorial->media()->where('status', '!=', MediaStatus::Uploading)->get();

        return view('livewire.media-manager', [
            'media' => $media,
            'busy' => $media->contains('status', MediaStatus::Processing),
            'offered' => MediaStore::current() !== null,
            'limits' => MediaLimits::all(),
        ]);
    }

    /** The page, checked again on every call: the owner only. */
    private function memorial(): Memorial
    {
        $memorial = Memorial::query()->findOrFail($this->memorialId);
        Gate::authorize('update', $memorial);

        return $memorial;
    }

    private function ownMedia(int $id): ?Media
    {
        return $this->memorial()->media()->whereKey($id)->first();
    }
}
