<?php

namespace App\Policies;

use App\Enums\Visibility;
use App\Models\Memorial;
use App\Models\User;

/**
 * Who may open and change a memorial page.
 *
 * - The owner may always open their own page, whatever its visibility.
 * - public: anyone, unless it is a living person who has not consented.
 * - link: anyone holding the secret key from the family's link.
 * - family: family members only. Only the owner for now; more family members come later.
 *
 * Visitors' messages are approved by the owner; on a page with no owner (বরেণ্য), by an admin.
 * Heirs are named only by the owner of their own page, while alive; not even an admin sees them.
 * A death is reported by a named heir whose phone is confirmed, or by the owner; an admin decides.
 */
class MemorialPolicy
{
    public function view(?User $user, Memorial $memorial, ?string $key = null): bool
    {
        if ($this->owns($user, $memorial)) {
            return true;
        }

        return match ($memorial->visibility) {
            Visibility::Public => $memorial->isPubliclyListed(),
            Visibility::Link => is_string($key) && $key !== '' && hash_equals($memorial->link_token, $key),
            Visibility::Family => false,
        };
    }

    /** Anyone signed in may make a page; they become its owner. */
    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, Memorial $memorial): bool
    {
        return $this->owns($user, $memorial);
    }

    /** Approve or delete visitors' messages: the family decides what is shown on their page. */
    public function moderate(User $user, Memorial $memorial): bool
    {
        return $memorial->owner_id === null ? $user->is_admin === true : $this->owns($user, $memorial);
    }

    public function manageHeirs(User $user, Memorial $memorial): bool
    {
        return $this->owns($user, $memorial) && $memorial->isOwnPageWhileAlive();
    }

    /** Tell us the person of an own page has died. Nothing changes until an admin approves. */
    public function reportDeath(User $user, Memorial $memorial): bool
    {
        if (! $memorial->isOwnPageWhileAlive()) {
            return false;
        }

        return $this->owns($user, $memorial) || $this->isNamedHeir($user, $memorial);
    }

    private function isNamedHeir(User $user, Memorial $memorial): bool
    {
        return $user->phone !== null && $user->phone_verified_at !== null
            && $memorial->heirs()->where('phone', $user->phone)->exists();
    }

    private function owns(?User $user, Memorial $memorial): bool
    {
        return $user !== null && $memorial->owner_id !== null && $memorial->owner_id === $user->id;
    }
}
