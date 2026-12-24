<?php

namespace App\Models;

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
