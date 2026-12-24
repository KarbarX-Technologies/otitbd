<?php

namespace App\Livewire;

use App\Enums\Audience;
use App\Enums\MediaKind;
use App\Enums\MediaStatus;
use App\Jobs\ProcessPhoto;
use App\Jobs\ProcessVideo;
use App\Models\Media;
use App\Models\Memorial;
use App\Support\FamilyInbox;
use App\Support\MediaLimits;
use App\Support\MediaStore;
use App\Support\Video;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * A page's photos and videos, for whoever manages them (the owner, or an admin on a page with
 * no owner) and for members, who see and change only what they added. The browser shrinks each photo (videos go as
 * they are), asks start() for a short-lived upload address, sends the file straight to storage
 * (R2), then calls finish().
 * The server never trusts the browser: the size is checked once the file is there, and the
 * file is decoded by content in the queued job.
 */
class MediaManager extends Component
{
    /** What the browser may send; GD decodes these. iPhone photos arrive as JPEG through the page. */
    public const PHOTO_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

    /** Videos ffmpeg reads: phone cameras (MP4, MOV, 3GP) and screen or web recordings. */
    public const VIDEO_TYPES = ['video/mp4', 'video/quicktime', 'video/webm', 'video/3gpp', 'video/x-matroska'];

    /** How long an upload address works. */
    public const UPLOAD_MINUTES = 15;

    #[Locked]
    public int $memorialId;

    /** @var array<int, string> Captions being edited, by media id. */
    public array $captions = [];

    public function mount(Memorial $memorial): void
    {
        Gate::authorize('contribute', $memorial);

        $this->memorialId = $memorial->id;
        $this->captions = $this->editable($memorial)->pluck('caption', 'id')->map(fn (?string $c): string => (string) $c)->all();
    }

    /**
     * Make a row for one photo or video and give the browser an address to send it to.
     *
     * @return array{id?: int, url?: string, error?: string}
     */
    public function start(string $kind, int $size, string $type): array
    {
        $memorial = $this->memorial();
        $store = MediaStore::current();
        $kind = MediaKind::tryFrom($kind);
        $video = $kind === MediaKind::Video;

        if ($store === null || $kind === null || ($video && ! Video::available())) {
            return ['error' => __($video ? 'media.video_unavailable' : 'media.unavailable')];
        }
        if (! in_array($type, $video ? self::VIDEO_TYPES : self::PHOTO_TYPES, true)) {
            return ['error' => __($video ? 'media.bad_video' : 'media.bad_type')];
        }
        if ($size < 1 || $size > self::maxBytes($kind)) {
            return ['error' => __($video ? 'media.video_too_big' : 'media.too_big', ['mb' => MediaLimits::all()[$video ? 'video_max_mb' : 'photo_max_mb']])];
        }

        $perPage = $video ? MediaLimits::videosPerPage() : MediaLimits::photosPerPage();
        $count = $memorial->media()->where('kind', $kind)->where('status', '!=', MediaStatus::Failed)->count();
        if ($count >= $perPage) {
            return ['error' => __($video ? 'media.too_many_videos' : 'media.too_many', ['count' => $perPage])];
        }

        $media = $memorial->media()->create([
            'uploaded_by' => Auth::id(),
            'kind' => $kind,
            'status' => MediaStatus::Uploading,
            'audience' => Gate::allows('manageMedia', $memorial) ? Audience::Everyone : Audience::Waiting,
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

        if ($size < 1 || $size > self::maxBytes($media->kind)) {
            $uploads->delete($media->upload_path);
            $media->update([
                'status' => MediaStatus::Failed,
                'error' => $size < 1 ? Media::ERROR_MISSING : Media::ERROR_TOO_BIG,
                'upload_path' => null,
            ]);

            return;
        }

        $media->update(['status' => MediaStatus::Processing]);
        if ($media->audience === Audience::Waiting) {
            FamilyInbox::tellOwner($media->memorial);
        }
        $media->kind === MediaKind::Video ? ProcessVideo::queueFor($media->id) : ProcessPhoto::dispatch($media->id);
    }

    /** Remove a photo, or an upload the browser gave up on. */
    public function remove(int $id): void
    {
        $this->ownMedia($id)?->delete();
        unset($this->captions[$id]);
    }

    public function saveCaption(int $id): void
    {
        $caption = $this->shownCaption($id);
        $manages = Gate::allows('manageMedia', $this->memorial());

        // Locked: an approval at this moment must not stay on words the owner has not read.
        $waits = DB::transaction(function () use ($id, $caption, $manages): bool {
            $media = $this->ownMedia($id, lock: true);
            if ($media === null || $caption === $media->caption) {
                return false;
            }

            // New words from a member have not been seen by the owner yet.
            $waits = $media->audience === Audience::Everyone && ! $manages;
            $media->update(['caption' => $caption] + ($waits ? ['audience' => Audience::Waiting] : []));

            return $waits;
        });

        if ($waits) {
            FamilyInbox::tellOwner($this->memorial());
        }
    }

    /** Everyone or only the family: for whoever manages the page's photos. */
    public function setAudience(int $id, string $audience): void
    {
        abort_unless($this->decides($this->memorial()), 403);

        if ($audience === Audience::Everyone->value) {
            // With the caption on this screen: a member may have changed theirs since.
            $caption = $this->shownCaption($id);
            DB::transaction(fn () => $this->ownMedia($id, lock: true)?->update(['audience' => Audience::Everyone, 'caption' => $caption]));
        } elseif ($audience === Audience::Family->value) {
            $this->ownMedia($id)?->update(['audience' => Audience::Family]);
        }
    }

    public function render(): View
    {
        $memorial = $this->memorial();
        $media = $this->editable($memorial)->where('status', '!=', MediaStatus::Uploading)->get();

        // Photos that arrived since the page was opened.
        $this->captions += $media->pluck('caption', 'id')->map(fn (?string $c): string => (string) $c)->all();

        return view('livewire.media-manager', [
            'media' => $media,
            'shared' => $memorial->takesMembers(),
            'manages' => $this->decides($memorial),
            'busy' => $media->contains('status', MediaStatus::Processing),
            'offered' => MediaStore::current() !== null,
            'videoOffered' => Video::available(),
            'limits' => MediaLimits::all(),
        ]);
    }

    private static function maxBytes(MediaKind $kind): int
    {
        return $kind === MediaKind::Video ? MediaLimits::videoMaxBytes() : MediaLimits::photoMaxBytes();
    }

    /** The page, checked again on every call. */
    private function memorial(): Memorial
    {
        $memorial = Memorial::query()->findOrFail($this->memorialId);
        Gate::authorize('contribute', $memorial);

        return $memorial;
    }

    private function ownMedia(int $id, bool $lock = false): ?Media
    {
        return $this->editable($this->memorial())->whereKey($id)->when($lock, fn ($query) => $query->lockForUpdate())->first();
    }

    /** The caption as it is on the screen, checked. */
    private function shownCaption(int $id): ?string
    {
        $this->validate(["captions.$id" => ['nullable', 'string', 'max:200']], [], ["captions.$id" => __('media.caption')]);
        $caption = trim((string) ($this->captions[$id] ?? ''));

        return $caption === '' ? null : $caption;
    }

    /** Only a page that relatives can join has photos for the family alone. */
    private function decides(Memorial $memorial): bool
    {
        return $memorial->takesMembers() && Gate::allows('manageMedia', $memorial);
    }

    /**
     * What this person may change here: the owner everything, a member what they added, an admin
     * (on a page with no owner) only what everyone sees anyway.
     *
     * @return HasMany<Media, Memorial>
     */
    private function editable(Memorial $memorial): HasMany
    {
        return match (true) {
            Gate::denies('manageMedia', $memorial) => $memorial->media()->where('uploaded_by', Auth::id()),
            $memorial->owner_id === null => $memorial->media()->where('audience', Audience::Everyone),
            default => $memorial->media(),
        };
    }
}
