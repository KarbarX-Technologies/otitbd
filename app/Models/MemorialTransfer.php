<?php

namespace App\Models;

use App\Enums\TransferCause;
use App\Enums\TransferKind;
use App\Enums\TransferStatus;
use Database\Factories\MemorialTransferFactory;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A page changing hands. While pending it is an owner's offer (to a member, or to a phone
 * number that is forgotten once decided) or a member's request to an admin. Afterwards it is
 * the record of what happened.
 *
 * @property int $id
 * @property int $memorial_id
 * @property int|null $from_user_id
 * @property int|null $to_user_id
 * @property string|null $to_phone
 * @property TransferKind $kind
 * @property TransferStatus $status
 * @property TransferCause|null $cause
 * @property string|null $reason
 * @property string|null $owner_answer
 * @property int|null $decided_by
 * @property Carbon|null $decided_at
 * @property Carbon $created_at
 */
#[Unguarded]
class MemorialTransfer extends Model
{
    /** @use HasFactory<MemorialTransferFactory> */
    use HasFactory, Prunable;

    /** An owner's offer ends by itself after this many days. */
    public const OFFER_DAYS = 30;

    /** An admin should wait this long for the owner's answer. */
    public const OWNER_ANSWER_DAYS = 14;

    public const AGREES = 'agrees';

    public const OBJECTS = 'objects';

    /**
     * Still waiting for an answer; an offer older than 30 days is not.
     *
     * @param  Builder<MemorialTransfer>  $query
     * @return Builder<MemorialTransfer>
     */
    public function scopeLive(Builder $query): Builder
    {
        return $query->where('status', TransferStatus::Pending)
            ->where(fn (Builder $q) => $q->where('kind', '!=', TransferKind::Owner)
                ->orWhere('created_at', '>', now()->subDays(self::OFFER_DAYS)));
    }

    /**
     * Offers made to this person, by account or by their confirmed number.
     *
     * @param  Builder<MemorialTransfer>  $query
     * @return Builder<MemorialTransfer>
     */
    public function scopeOfferedTo(Builder $query, User $user): Builder
    {
        $phone = $user->phone_verified_at !== null ? $user->phone : null;

        return $query->where('kind', TransferKind::Owner)
            ->where(fn (Builder $q) => $q->where('to_user_id', $user->id)
                ->when($phone !== null, fn (Builder $or) => $or->orWhere('to_phone', $phone)));
    }

    /**
     * An offer nobody answered goes with the number typed for it.
     *
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        return static::query()->where('kind', TransferKind::Owner)->where('status', TransferStatus::Pending)
            ->where('created_at', '<=', now()->subDays(self::OFFER_DAYS));
    }

    public function isFor(User $user): bool
    {
        return $this->to_user_id === $user->id
            || ($this->to_phone !== null && $user->phone_verified_at !== null && $this->to_phone === $user->phone);
    }

    /** @return BelongsTo<Memorial, $this> */
    public function memorial(): BelongsTo
    {
        return $this->belongsTo(Memorial::class);
    }

    /** @return BelongsTo<User, $this> */
    public function from(): BelongsTo
    {
        return $this->belongsTo(User::class, 'from_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function to(): BelongsTo
    {
        return $this->belongsTo(User::class, 'to_user_id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'kind' => TransferKind::class,
            'status' => TransferStatus::class,
            'cause' => TransferCause::class,
            'decided_at' => 'datetime',
        ];
    }
}
