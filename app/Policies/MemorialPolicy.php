<?php

namespace App\Policies;

use App\Enums\Visibility;
use App\Models\Memorial;
use App\Models\MemorialMember;
use App\Models\User;

/**
 * Who may open and change a memorial page.
 *
 * - The owner may always open their own page, whatever its visibility.
 * - public: anyone, unless it is a living person who has not consented.
 * - link: anyone holding the secret key from the family's link.
 * - family: the owner and the relatives who have joined (memorial_members, active).
 *
 * Visitors' messages are approved by the owner; on a page with no owner (বরেণ্য), by an admin.
 * Photos and videos are the owner's; members add and change only their own; an admin may add them only while a page has no owner, to
 * prepare it for a relative. Not on a বরেণ্য page: those photos need a free licence and credit.
 * The family tree of an own page while alive may have members too: they see and add relatives, and
 * cannot open the page. Rules about the tree ask isTreeFamily(), rules about the page isFamily().
 * Heirs are named only by the owner of their own page, while alive; not even an admin sees them.
 * A death is reported by a named heir whose phone is confirmed, or by the owner; an admin decides.
 */
class MemorialPolicy
{
    public function view(?User $user, Memorial $memorial, ?string $key = null): bool
    {
        if ($memorial->isFamily($user)) {
            return true;
        }

        return match ($memorial->visibility) {
            Visibility::Public => $memorial->isPubliclyListed(),
            Visibility::Link => is_string($key) && $key !== '' && hash_equals($memorial->link_token, $key),
            Visibility::Family => false,
        };
    }

    /** Open the family tree: whoever may open the page, and the tree's own family. */
    public function viewTree(?User $user, Memorial $memorial, ?string $key = null): bool
    {
        return $memorial->isTreeFamily($user) || $this->view($user, $memorial, $key);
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

    /** Add, caption and remove photos and videos. */
    public function manageMedia(User $user, Memorial $memorial): bool
    {
        if ($memorial->owner_id === null && $memorial->notable_field === null) {
            return $user->is_admin === true;
        }

        return $this->owns($user, $memorial);
    }

    /** Add photos, videos and a story: whoever manages them, and members of a page with an owner. */
    public function contribute(User $user, Memorial $memorial): bool
    {
        return $this->manageMedia($user, $memorial) || ($memorial->takesMembers() && $memorial->hasActiveMember($user));
    }

    /** Write one's own memory: the owner and members, on a page that has an owner. */
    public function tellStory(User $user, Memorial $memorial): bool
    {
        return $memorial->takesMembers() && $memorial->isFamily($user);
    }

    /** Decide who sees what the family added. */
    public function approve(User $user, Memorial $memorial): bool
    {
        return $this->owns($user, $memorial) && $memorial->takesMembers();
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

    /** Give the page to someone else. An own page while alive goes to an heir instead. */
    public function transfer(User $user, Memorial $memorial): bool
    {
        return $this->owns($user, $memorial) && $memorial->takesMembers();
    }

    /** Ask an admin for the page: a member, also when the owner's account is gone. */
    public function requestPage(User $user, Memorial $memorial): bool
    {
        return ! $this->owns($user, $memorial) && $memorial->hasActiveMember($user);
    }

    /** See who is in the family. */
    public function seeFamily(User $user, Memorial $memorial): bool
    {
        return $memorial->isTreeFamily($user) && (! $memorial->isOwnPageWhileAlive() || $memorial->takesTreeMembers());
    }

    /** Send someone in the family a link to join. */
    public function invite(User $user, Memorial $memorial): bool
    {
        return $memorial->takesTreeMembers() && $memorial->isTreeFamily($user);
    }

    /** Add people to the family tree: the page's family, also on one's own page. Not on a page with no owner. */
    public function growTree(User $user, Memorial $memorial): bool
    {
        return $memorial->owner_id !== null && $memorial->notable_field === null && $memorial->isTreeFamily($user);
    }

    /** Remove a relative, or answer anyone who asks to join. */
    public function manageMembers(User $user, Memorial $memorial): bool
    {
        return $this->owns($user, $memorial) && $memorial->takesTreeMembers();
    }

    /** Say yes or no to one person: the owner, or the relative who invited them. */
    public function confirmMember(User $user, Memorial $memorial, MemorialMember $member): bool
    {
        return $member->memorial_id === $memorial->id && $memorial->takesTreeMembers()
            && ($this->owns($user, $memorial) || (! $member->waitsForOwner() && $member->invited_by === $user->id && $memorial->isTreeMember($user)));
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
