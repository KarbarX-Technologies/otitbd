<?php

namespace App\Models;

use App\Enums\Audience;
use App\Enums\MediaKind;
use App\Enums\MediaStatus;
use App\Jobs\RenameMemorialMedia;
use App\Support\MediaStore;
use Database\Factories\MediaFactory;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * A photo or video on a memorial page. The browser sends the file straight to storage
 * (upload_path); a queued job converts it into the files that are shown (path, thumb_path)
 * and removes the upload. Originals are never kept.
 *
 * @property int $id
 * @property int $memorial_id
 * @property int|null $uploaded_by
 * @property MediaKind $kind
 * @property MediaStatus $status
 * @property Audience $audience
 * @property string $disk
 * @property string|null $upload_path
 * @property string|null $path
 * @property string|null $thumb_path
 * @property int|null $width
 * @property int|null $height
 * @property int|null $duration_seconds
 * @property int|null $size_bytes
 * @property string|null $caption
 * @property string|null $credit
 * @property string|null $credit_url
 * @property int $position
 * @property string|null $error
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read User|null $uploader
 */
#[Unguarded]
class Media extends Model
{
    /** @use HasFactory<MediaFactory> */
    use HasFactory, Prunable;

    /** Why a file could not be used; the owner's screen says it in words. */
    public const ERROR_MISSING = 'missing';

    public const ERROR_TOO_BIG = 'too_big';

    public const ERROR_UNREADABLE = 'unreadable';

    public const ERROR_NOT_STORED = 'not_stored';

    public const ERROR_TOO_LONG = 'too_long';

    protected static function booted(): void
    {
        // The files go with the row: a deleted photo is gone from storage too.
        static::deleted(function (Media $media): void {
            $media->deleteFiles();
        });

        // No longer for everyone: a link someone saved must stop working.
        static::updated(function (Media $media): void {
            if ($media->path !== null && $media->getOriginal('audience') === Audience::Everyone && $media->audience !== Audience::Everyone) {
                RenameMemorialMedia::dispatch($media->memorial_id, $media->id);
            }
        });
    }

    /**
     * Uploads the browser never finished (a day old), and failed ones the owner left (a week).
     *
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        return static::query()->where(fn (Builder $query) => $query
            ->where(fn (Builder $q) => $q->where('status', MediaStatus::Uploading)->where('updated_at', '<', now()->subDay()))
            ->orWhere(fn (Builder $q) => $q->where('status', MediaStatus::Failed)->where('updated_at', '<', now()->subWeek())));
    }

    /** Remove every file of this row, wherever it is. A file already gone is fine. */
    public function deleteFiles(): void
    {
        try {
            if ($this->upload_path !== null) {
                MediaStore::uploads($this->disk)->delete($this->upload_path);
            }

            $files = array_values(array_filter([$this->path, $this->thumb_path]));
            if ($files !== []) {
                MediaStore::files($this->disk)->delete($files);
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** The shown file's address. */
    public function url(): ?string
    {
        return $this->path === null ? null : MediaStore::files($this->disk)->url($this->path);
    }

    /** The small copy's address. */
    public function thumbUrl(): ?string
    {
        return $this->thumb_path === null ? null : MediaStore::files($this->disk)->url($this->thumb_path);
    }

    /** Of the words shown with it, so an owner approves only what they saw. The file never changes. */
    public function fingerprint(): string
    {
        return hash('sha256', (string) $this->caption);
    }

    /** @return BelongsTo<Memorial, $this> */
    public function memorial(): BelongsTo
    {
        return $this->belongsTo(Memorial::class);
    }

    /**
     * What this person may see on this page: everything for its family, else only what is for
     * everyone. The page itself is checked first, by MemorialPolicy::view.
     *
     * @param  Builder<Media>  $query
     * @return Builder<Media>
     */
    public function scopeVisibleTo(Builder $query, ?User $user, Memorial $memorial): Builder
    {
        return $memorial->isFamily($user) ? $query : $query->where('audience', Audience::Everyone);
    }

    /** @return BelongsTo<User, $this> */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'kind' => MediaKind::class,
            'status' => MediaStatus::class,
            'audience' => Audience::class,
        ];
    }
}
