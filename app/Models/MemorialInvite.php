<?php

namespace App\Models;

use App\Enums\KinWords;
use App\Support\FamilyTree;
use App\Support\Kinship;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * A link that lets one person ask to join a page's family. Its secret is never stored, only
 * a hash, so nobody who reads the database can use it.
 *
 * @property int $id
 * @property int $memorial_id
 * @property int $created_by
 * @property string $token_hash
 * @property Carbon $expires_at
 * @property int|null $person_id
 * @property int|null $used_by
 * @property Carbon|null $used_at
 */
#[Unguarded]
class MemorialInvite extends Model
{
    public const DAYS = 14;

    /** Make an invitation, perhaps as someone in the tree; the returned secret goes in the link and is not kept. */
    public static function issue(Memorial $memorial, User $by, ?Person $as = null): string
    {
        $token = Str::random(40);
        self::query()->create([
            'memorial_id' => $memorial->id,
            'created_by' => $by->id,
            'person_id' => $as?->id,
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addDays(self::DAYS),
        ]);

        return $token;
    }

    /** The invitation of this link, if it may still be used and its sender is still family. */
    public static function usable(string $token): ?self
    {
        $invite = self::query()->with(['memorial', 'creator'])
            ->where('token_hash', hash('sha256', $token))
            ->whereNull('used_at')->where('expires_at', '>', now())->first();

        return $invite !== null && $invite->memorial->takesTreeMembers() && $invite->memorial->isTreeFamily($invite->creator) ? $invite : null;
    }

    /** Who in the tree it was sent to, while that entry is still nobody's. Their name is only for someone signed in. */
    public function invitedAs(): ?Person
    {
        $person = $this->person;

        return $person !== null && $person->is_living && $person->user_id === null && $person->memorial_id === null
            && $person->home_memorial_id === $this->memorial_id ? $person : null;
    }

    /** What the person of the page calls them, by the tree as its sender sees it; null when it does not say. */
    public function relation(): ?string
    {
        $person = $this->invitedAs();
        if ($person === null) {
            return null;
        }
        $tree = FamilyTree::open($this->memorial, $this->creator);
        if ($tree->root === null) {
            return null;
        }
        $kin = new Kinship($tree, $tree->root, $this->memorial->owner->kin_words ?? KinWords::Dada);
        $word = $kin->distance($person) === null ? null : $kin->name($person);

        return $word !== null && mb_strlen($word) <= 40 ? $word : null;
    }

    /** @return BelongsTo<Memorial, $this> */
    public function memorial(): BelongsTo
    {
        return $this->belongsTo(Memorial::class);
    }

    /** @return BelongsTo<Person, $this> */
    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'used_at' => 'datetime'];
    }
}
