<?php

namespace App\Actions;

use App\Enums\MemberStatus;
use App\Models\Memorial;
use App\Models\MemorialInvite;
use App\Models\MemorialMember;
use App\Models\Person;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Someone asks to join a page's family, with an invitation or by themselves. They only wait:
 * nothing opens until the inviter or the owner says yes. Only someone invited as an entry in the
 * tree, whose confirmed phone is the number the family saved there, is let in at once.
 */
class JoinFamily
{
    public const WAITING = 'waiting';

    public const JOINED = 'joined';

    public const ALREADY = 'already';

    public const CLOSED = 'closed';

    public const TOO_MANY = 'too_many';

    public const TOO_SOON = 'too_soon';

    /** @param Person|null $as the entry they were invited as, when they said it is them */
    public function handle(Memorial $memorial, User $user, string $name, string $relation, ?MemorialInvite $invite = null, ?Person $as = null): string
    {
        return DB::transaction(function () use ($memorial, $user, $name, $relation, $invite, $as): string {
            // The page, then the account: two requests at once cannot pass a limit together.
            $memorial = Memorial::query()->lockForUpdate()->findOrFail($memorial->id);
            User::query()->lockForUpdate()->findOrFail($user->id);

            // The tree of a living person's own page is joined only by invitation.
            if (! ($invite === null ? $memorial->takesMembers() : $memorial->takesTreeMembers())) {
                return self::CLOSED;
            }
            if ($memorial->isTreeFamily($user)) {
                return self::ALREADY;
            }

            $row = $memorial->members()->where('user_id', $user->id)->first();

            if ($invite !== null) {
                $used = MemorialInvite::query()->whereKey($invite->id)->whereNull('used_at')->where('expires_at', '>', now())
                    ->update(['used_by' => $user->id, 'used_at' => now()]);
                if ($used === 0) {
                    return self::CLOSED;
                }
                // "Not me": a later yes must not give them an entry, not even from an earlier link.
                if ($as === null && $invite->person_id !== null) {
                    MemorialInvite::query()->where('memorial_id', $memorial->id)->where('used_by', $user->id)->update(['person_id' => null]);
                }
            } else {
                if ($row?->status === MemberStatus::Pending) {
                    return self::WAITING;
                }
                if ($row?->decided_at?->gt(now()->subDays(MemorialMember::ASK_AGAIN_DAYS))) {
                    return self::TOO_SOON;
                }
                if (MemorialMember::query()->pending()->where('user_id', $user->id)->whereNull('invited_by')->count() >= MemorialMember::MAX_WAITING) {
                    return self::TOO_MANY;
                }
            }

            // Someone who was refused or removed before always waits.
            $isKnown = $invite !== null && $as !== null && $row?->decided_by === null && $this->hasPhoneOf($user, $as);

            $memorial->members()->updateOrCreate(['user_id' => $user->id], [
                'name' => $name,
                'relation' => $relation,
                'status' => $isKnown ? MemberStatus::Active : MemberStatus::Pending,
                'invited_by' => $invite?->created_by,
                // Who said no before, if anyone: another member cannot undo that (waitsForOwner).
                'decided_by' => $isKnown ? $invite->created_by : $row?->decided_by,
                'decided_at' => $isKnown ? now() : null,
            ]);
            if (blank($user->name)) {
                $user->update(['name' => $name]);
            }

            if ($isKnown) {
                $as->claimFor($user);

                return self::JOINED;
            }

            return self::WAITING;
        });
    }

    /** The account's number is confirmed by SMS, and is the one the family gave for this entry. */
    private function hasPhoneOf(User $user, Person $person): bool
    {
        return $user->phone !== null && $user->phone_verified_at !== null
            && $person->mayHavePhone() && $person->phone === $user->phone;
    }
}
