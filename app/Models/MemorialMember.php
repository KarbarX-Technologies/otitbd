<?php

namespace App\Models;

use App\Enums\MemberStatus;
use Database\Factories\MemorialMemberFactory;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A relative who has joined a page's family, or asked to. Only an active one sees anything.
 *
 * @property int $id
 * @property int $memorial_id
 * @property int $user_id
 * @property string|null $name
 * @property string|null $relation
 * @property MemberStatus $status
 * @property int|null $invited_by
 * @property int|null $decided_by
 * @property Carbon|null $decided_at
 * @property Carbon|null $asked_side_at
 */
#[Unguarded]
class MemorialMember extends Model
{
    /** @use HasFactory<MemorialMemberFactory> */
    use HasFactory;

    /** Requests to join that one account may have waiting, over all pages. */
    public const MAX_WAITING = 5;

    /** Days before a declined person may ask the same page again. */
    public const ASK_AGAIN_DAYS = 30;

    /**
     * @param  Builder<MemorialMember>  $query
     * @return Builder<MemorialMember>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', MemberStatus::Active);
    }

    /**
     * @param  Builder<MemorialMember>  $query
     * @return Builder<MemorialMember>
     */
    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', MemberStatus::Pending);
    }

    /** Their name for the family; never empty. */
    public function label(): string
    {
        return filled($this->name) ? (string) $this->name : (string) __('family.someone');
    }

    /** Only the owner can let them in: they asked by themselves, or someone other than their inviter said no before. */
    public function waitsForOwner(): bool
    {
        return $this->invited_by === null || ($this->decided_by !== null && $this->decided_by !== $this->invited_by);
    }

    /** @return BelongsTo<Memorial, $this> */
    public function memorial(): BelongsTo
    {
        return $this->belongsTo(Memorial::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['status' => MemberStatus::class, 'decided_at' => 'datetime', 'asked_side_at' => 'datetime'];
    }
}
