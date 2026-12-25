<?php

namespace App\Policies;

use App\Models\FamilyLink;
use App\Models\Memorial;
use App\Models\Person;
use App\Models\User;

/**
 * Who may open and change an entry in the family tree. Seeing someone in the drawn tree is
 * decided by App\Support\FamilyTree; an admin who is not family has no rights here.
 *
 * - The family of the page an entry was added from may open it and add relatives.
 * - The page's owner may correct or remove anyone; a member only those they added.
 * - The person themselves may correct their name and take themselves out.
 */
class PersonPolicy
{
    public function view(User $user, Person $person): bool
    {
        return $person->user_id === $user->id || $person->home->isTreeFamily($user) || $person->memorial?->isTreeFamily($user) === true;
    }

    public function update(User $user, Person $person): bool
    {
        return $person->user_id === $user->id || $this->looksAfter($user, $person);
    }

    /** Give, change or take away the number of someone living. Who may read it: App\Support\FamilyTree::phoneOf(). */
    public function changePhone(User $user, Person $person): bool
    {
        return $person->isAlive() && $this->update($user, $person);
    }

    /** Give or change the photo of someone living; for someone who has died, makePage(). Who sees it: App\Support\FamilyTree::photoOf(). */
    public function changePhoto(User $user, Person $person): bool
    {
        return $person->isAlive() && $this->update($user, $person);
    }

    /** Take the photo out of the tree: also the owner of their own page, who may have put it there. */
    public function removePhoto(User $user, Person $person): bool
    {
        return $this->update($user, $person) || $person->memorial?->owner_id === $user->id;
    }

    /** Read the number on its form: the family it was given to, and the person whose it is. */
    public function seePhone(User $user, Person $person): bool
    {
        return $person->mayHavePhone() && ($person->user_id === $user->id || $person->home->isTreeFamily($user));
    }

    /**
     * Correct more than the name. Marking someone as passed away shows their name to visitors,
     * so for someone who has an account here only the page's owner may do it.
     */
    public function updateFacts(User $user, Person $person): bool
    {
        return $person->user_id !== null ? $person->home->owner_id === $user->id : $this->looksAfter($user, $person);
    }

    /** The person a page is about stays in that page's tree. */
    public function remove(User $user, Person $person): bool
    {
        return ! $person->isRoot() && $this->update($user, $person);
    }

    /** "এটি আমি": a living entry nobody has claimed, once in each page's tree. */
    public function claim(User $user, Person $person): bool
    {
        return $this->isUnclaimed($person) && $person->home->isTreeFamily($user)
            && $person->home->people()->where('user_id', $user->id)->doesntExist();
    }

    /** Take "এটি আমি" back: the person, or the owner who sees it is someone else. Not on an own page. */
    public function unclaim(User $user, Person $person): bool
    {
        return $person->user_id !== null && $person->memorial_id === null
            && ($person->user_id === $user->id || $person->home->owner_id === $user->id);
    }

    /** Undo the joining of two pages: the owner of either. */
    public function unlink(User $user, Person $person, FamilyLink $link): bool
    {
        return in_array($person->id, [$link->from_person_id, $link->to_person_id], true)
            && $link->from->home_memorial_id !== $link->to->home_memorial_id
            && in_array($user->id, [$link->from->home->owner_id, $link->to->home->owner_id], true);
    }

    /** Send a link to join as this person. */
    public function invite(User $user, Person $person): bool
    {
        return $this->isUnclaimed($person) && $person->home->takesTreeMembers() && $person->home->isTreeFamily($user);
    }

    /** Make a memorial page for someone who has passed away. */
    public function makePage(User $user, Person $person): bool
    {
        return ! $person->is_living && $person->memorial_id === null && $person->home->isTreeFamily($user);
    }

    /** Give the entry a page the user already looks after. */
    public function connectPage(User $user, Person $person, ?Memorial $memorial = null): bool
    {
        return ! $person->is_living && $person->memorial_id === null && $this->looksAfter($user, $person)
            && ($memorial === null || ($memorial->owner_id === $user->id && $memorial->notable_field === null && ! $memorial->isOwnPageWhileAlive()));
    }

    /** Send another family a link that says this person is in both trees. Not about oneself: that is for the other family to ask. */
    public function joinTrees(User $user, Person $person): bool
    {
        return $this->answerJoin($user, $person) && $person->user_id !== $user->id;
    }

    /** Answer such a link with this entry: the owner of its page, since it concerns the whole tree. */
    public function answerJoin(User $user, Person $person): bool
    {
        return $person->home->owner_id === $user->id && $person->home->notable_field === null;
    }

    private function isUnclaimed(Person $person): bool
    {
        return $person->is_living && $person->user_id === null && $person->memorial_id === null;
    }

    private function looksAfter(User $user, Person $person): bool
    {
        return $person->home->owner_id === $user->id || ($person->added_by === $user->id && $person->home->isTreeFamily($user));
    }
}
