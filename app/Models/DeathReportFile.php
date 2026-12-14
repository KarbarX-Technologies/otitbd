<?php

namespace App\Models;

use App\Support\ClaimFiles;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A paper or photo sent with a death claim. Private: admins open it through a short-lived link.
 *
 * @property int $id
 * @property int $death_report_id
 * @property string $disk
 * @property string $path
 * @property string $name
 * @property string $mime
 * @property int $size_bytes
 * @property Carbon|null $uploaded_at
 * @property Carbon $created_at
 */
#[Unguarded]
class DeathReportFile extends Model
{
    protected static function booted(): void
    {
        // The row and the stored file go together.
        static::deleting(function (DeathReportFile $file): void {
            ClaimFiles::disk($file->disk)->delete($file->path);
        });
    }

    /** @return BelongsTo<DeathReport, $this> */
    public function report(): BelongsTo
    {
        return $this->belongsTo(DeathReport::class, 'death_report_id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['uploaded_at' => 'datetime', 'size_bytes' => 'integer'];
    }
}
