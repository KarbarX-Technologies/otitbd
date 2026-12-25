<?php

namespace App\Models;

use App\Enums\RelativeRequestStatus;
use Database\Factories\RelativeRequestFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * "How are we related?", asked by typing a phone number. Only the one asked learns of it, and
 * only when App\Jobs\DeliverRelativeRequest finds that they may be.
 *
 * @property int $id
 * @property int $asker_id
 * @property int|null $asked_id
 * @property string|null $phone what the asker typed (E.164); forgotten on a yes and after 30 days
 * @property RelativeRequestStatus $status never shown to the asker unless it is Agreed
 * @property Carbon|null $answered_at
 * @property Carbon|null $created_at
 * @property-read User $asker
 * @property-read User|null $asked
 */
#[Fillable(['asker_id', 'asked_id', 'phone', 'status', 'answered_at'])]
#[Hidden(['phone', 'asked_id', 'status'])]
class RelativeRequest extends Model
{
    /** @use HasFactory<RelativeRequestFactory> */
    use HasFactory;

    /** How long a question stays open, and how long the number is kept. */
    public const DAYS = 30;

    /** How long a "no" keeps the same person from asking again. */
    public const MONTHS_AFTER_NO = 6;

    public const A_DAY = 5;

    public const A_MONTH = 20;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['phone' => 'encrypted', 'status' => RelativeRequestStatus::class, 'answered_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function asker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'asker_id');
    }

    /** @return BelongsTo<User, $this> */
    public function asked(): BelongsTo
    {
        return $this->belongsTo(User::class, 'asked_id');
    }

    /** The other one of the two. */
    public function other(User $user): ?User
    {
        return $this->asker_id === $user->id ? $this->asked : $this->asker;
    }

    /**
     * @param  Builder<RelativeRequest>  $query
     * @return Builder<RelativeRequest>
     */
    public function scopeRecent(Builder $query): Builder
    {
        return $query->where('created_at', '>', now()->subDays(self::DAYS));
    }

    /**
     * What the asker sees as waiting, whatever has become of it.
     *
     * @param  Builder<RelativeRequest>  $query
     * @return Builder<RelativeRequest>
     */
    public function scopeOpenFor(Builder $query, User $asker): Builder
    {
        return $query->recent()->where('asker_id', $asker->id)->whereNotNull('phone');
    }

    /**
     * @param  Builder<RelativeRequest>  $query
     * @return Builder<RelativeRequest>
     */
    public function scopeWaitingFor(Builder $query, User $asked): Builder
    {
        return $query->recent()->where('asked_id', $asked->id)->where('status', RelativeRequestStatus::Waiting)
            // Turned off: nothing waits, also not what was asked before.
            ->when($asked->phone_asks_off_at !== null, fn (Builder $none) => $none->whereKey([]));
    }

    /**
     * @param  Builder<RelativeRequest>  $query
     * @return Builder<RelativeRequest>
     */
    public function scopeAgreedWith(Builder $query, User $user): Builder
    {
        return $query->where('status', RelativeRequestStatus::Agreed)->whereNotNull('asked_id')
            ->where(fn (Builder $either) => $either->where('asker_id', $user->id)->orWhere('asked_id', $user->id));
    }
}
