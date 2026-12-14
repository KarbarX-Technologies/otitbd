<?php

namespace App\Models;

use App\Enums\DatePrecision;
use App\Enums\DeathReportStatus;
use Database\Factories\DeathReportFactory;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An heir's (or the owner's) report that the person of an own page has died. The page changes
 * only when an admin approves it (see ApproveDeathReport).
 *
 * @property int $id
 * @property int $memorial_id
 * @property int|null $reporter_id
 * @property Carbon $death_date
 * @property DatePrecision $death_precision
 * @property string|null $note
 * @property DeathReportStatus $status
 * @property int|null $decided_by
 * @property Carbon|null $decided_at
 * @property Carbon $created_at
 */
#[Unguarded]
class DeathReport extends Model
{
    /** @use HasFactory<DeathReportFactory> */
    use HasFactory;

    /** @var array<string, mixed> */
    protected $attributes = ['status' => 'pending'];

    /** @return BelongsTo<Memorial, $this> */
    public function memorial(): BelongsTo
    {
        return $this->belongsTo(Memorial::class);
    }

    /** @return BelongsTo<User, $this> */
    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_id');
    }

    /** The reported date as people read it, in the visitor's language (digits localised in Blade). */
    public function deathDateText(): string
    {
        return match ($this->death_precision) {
            DatePrecision::Day => $this->death_date->locale(app()->getLocale())->translatedFormat('j F Y'),
            DatePrecision::Year => (string) $this->death_date->year,
            DatePrecision::About => __('heirs.report.about_year', ['year' => $this->death_date->year]),
        };
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'death_date' => 'date',
            'death_precision' => DatePrecision::class,
            'status' => DeathReportStatus::class,
            'decided_at' => 'datetime',
        ];
    }
}
