<?php

namespace App\Models;

use App\Enums\MediaStatus;
use App\Support\MediaStore;
use Database\Factories\PersonPhotoFactory;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * The photo of someone in a family tree: given while they are living, or the one that started the
 * page of someone who has died, whose family sees it here while the page stays closed to them.
 * Who may see it: App\Support\FamilyTree::photoOf(). The browser sends the file straight to storage
 * (upload_path); a queued job makes one small WebP of it (path) and removes the upload.
 *
 * @property int $id
 * @property int $person_id
 * @property int|null $uploaded_by
 * @property MediaStatus $status
 * @property string $disk
 * @property string|null $upload_path
 * @property string|null $path
 * @property int|null $size_bytes
 * @property string|null $error a Media::ERROR_*
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Unguarded]
class PersonPhoto extends Model
{
    /** @use HasFactory<PersonPhotoFactory> */
    use HasFactory, Prunable;

    protected static function booted(): void
    {
        // The files go with the row.
        static::deleted(function (PersonPhoto $photo): void {
            $photo->deleteFiles();
        });
    }

    /**
     * Uploads the browser never finished (a day old), and failed ones (a week).
     *
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        return static::query()->where(fn (Builder $query) => $query
            ->where(fn (Builder $q) => $q->where('status', MediaStatus::Uploading)->where('updated_at', '<', now()->subDay()))
            ->orWhere(fn (Builder $q) => $q->where('status', MediaStatus::Failed)->where('updated_at', '<', now()->subWeek())));
    }

    public function url(): ?string
    {
        return $this->path === null ? null : MediaStore::files($this->disk)->url($this->path);
    }

    /** @return BelongsTo<Person, $this> */
    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    /** A file already gone is fine. */
    private function deleteFiles(): void
    {
        try {
            if ($this->upload_path !== null) {
                MediaStore::uploads($this->disk)->delete($this->upload_path);
            }
            if ($this->path !== null) {
                MediaStore::files($this->disk)->delete($this->path);
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['status' => MediaStatus::class];
    }
}
