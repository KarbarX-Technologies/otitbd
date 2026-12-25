<?php

namespace App\Models;

use App\Enums\JoinStatus;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * "These two entries are the same person", said by the owners of two pages. Both entries stay as
 * they are; the tree draws them as one while this is joined. Changed only by App\Actions\JoinTrees.
 *
 * @property int $id
 * @property int $person_id the entry of the family that sent the link
 * @property int|null $duplicate_id the entry the other family chose
 * @property int|null $requested_by
 * @property JoinStatus $status
 * @property string|null $token_hash
 * @property Carbon|null $expires_at
 * @property int|null $part_of_id
 * @property int|null $decided_by
 * @property Carbon|null $decided_at
 */
#[Hidden(['token_hash'])]
#[Unguarded]
class PersonMergeRequest extends Model
{
    /** A link is open this long, as an invitation is. */
    public const DAYS = MemorialInvite::DAYS;

    /** The request of this link, if it may still be answered and its sender still looks after the page. */
    public static function usable(string $token): ?self
    {
        $request = self::query()->with('person.home.owner')->where('token_hash', hash('sha256', $token))
            ->where('status', JoinStatus::Sent)->where('expires_at', '>', now())->first();

        return $request !== null && $request->requested_by !== null && $request->person->home->owner_id === $request->requested_by ? $request : null;
    }

    /**
     * Entries of these people in other families' trees, however many families away, and themselves.
     *
     * @param  list<int>  $ids
     * @return list<int>
     */
    public static function withSame(array $ids): array
    {
        $found = $new = array_values(array_unique($ids));
        while ($new !== []) {
            $ends = self::query()->joined()->touching($new)->get(['person_id', 'duplicate_id'])
                ->flatMap(fn (self $join): array => [$join->person_id, (int) $join->duplicate_id])->unique()->all();
            $new = array_values(array_diff($ends, $found));
            $found = [...$found, ...$new];
        }

        return $found;
    }

    /**
     * @param  Builder<PersonMergeRequest>  $query
     * @return Builder<PersonMergeRequest>
     */
    public function scopeJoined(Builder $query): Builder
    {
        return $query->where('status', JoinStatus::Joined);
    }

    /**
     * @param  Builder<PersonMergeRequest>  $query
     * @param  list<int>  $ids
     * @return Builder<PersonMergeRequest>
     */
    public function scopeTouching(Builder $query, array $ids): Builder
    {
        return $query->where(fn (Builder $either) => $either->whereIn('person_id', $ids)->orWhereIn('duplicate_id', $ids));
    }

    /**
     * Answers that wait for this owner's yes or no.
     *
     * @param  Builder<PersonMergeRequest>  $query
     * @return Builder<PersonMergeRequest>
     */
    public function scopeWaitingFor(Builder $query, User $owner): Builder
    {
        return $query->where('status', JoinStatus::Chosen)->whereNull('part_of_id')
            ->whereHas('person.home', fn (Builder $page) => $page->where('owner_id', $owner->id));
    }

    /** The entry on the other side from this one. */
    public function other(Person $person): ?Person
    {
        return $this->person_id === $person->id ? $this->duplicate : $this->person;
    }

    /** @return BelongsTo<Person, $this> */
    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    /** @return BelongsTo<Person, $this> */
    public function duplicate(): BelongsTo
    {
        return $this->belongsTo(Person::class, 'duplicate_id');
    }

    /**
     * A father, mother or spouse who is the same too.
     *
     * @return HasMany<PersonMergeRequest, $this>
     */
    public function parts(): HasMany
    {
        return $this->hasMany(self::class, 'part_of_id')->orderBy('id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['status' => JoinStatus::class, 'expires_at' => 'datetime', 'decided_at' => 'datetime'];
    }
}
