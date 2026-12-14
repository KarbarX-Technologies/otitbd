<?php

namespace App\Models;

use Database\Factories\MemorialMessageFactory;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A visitor's message of remembrance on a memorial page. It waits until the family (or, on a
 * page with no owner, an admin) approves it; only approved messages are ever shown.
 *
 * @property int $id
 * @property int $memorial_id
 * @property int|null $user_id
 * @property string $author_name
 * @property string $body
 * @property Carbon|null $approved_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Unguarded]
class MemorialMessage extends Model
{
    /** @use HasFactory<MemorialMessageFactory> */
    use HasFactory;

    /**
     * @param  Builder<MemorialMessage>  $query
     * @return Builder<MemorialMessage>
     */
    public function scopeApproved(Builder $query): Builder
    {
        return $query->whereNotNull('approved_at');
    }

    /**
     * @param  Builder<MemorialMessage>  $query
     * @return Builder<MemorialMessage>
     */
    public function scopePending(Builder $query): Builder
    {
        return $query->whereNull('approved_at');
    }

    /** @return BelongsTo<Memorial, $this> */
    public function memorial(): BelongsTo
    {
        return $this->belongsTo(Memorial::class);
    }

    protected function casts(): array
    {
        return ['approved_at' => 'datetime'];
    }
}
