<?php

namespace App\Models;

use App\Enums\LinkType;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Parent of, or married to. It counts only once approved. Made only by App\Actions\LinkPeople.
 *
 * @property int $id
 * @property LinkType $type
 * @property int $from_person_id
 * @property int $to_person_id
 * @property int|null $position the child's place among this parent's children, 1 for the eldest
 * @property int|null $requested_by
 * @property Carbon|null $approved_at
 */
#[Unguarded]
class FamilyLink extends Model
{
    /**
     * Approved links that touch any of these people.
     *
     * @param  Builder<FamilyLink>  $query
     * @param  list<int>  $ids
     * @return Builder<FamilyLink>
     */
    public function scopeTouching(Builder $query, array $ids): Builder
    {
        return $query->whereNotNull('approved_at')
            ->where(fn (Builder $either) => $either->whereIn('from_person_id', $ids)->orWhereIn('to_person_id', $ids));
    }

    /** @return BelongsTo<Person, $this> */
    public function from(): BelongsTo
    {
        return $this->belongsTo(Person::class, 'from_person_id');
    }

    /** @return BelongsTo<Person, $this> */
    public function to(): BelongsTo
    {
        return $this->belongsTo(Person::class, 'to_person_id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['type' => LinkType::class, 'approved_at' => 'datetime'];
    }
}
