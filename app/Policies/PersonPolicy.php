<?php

namespace App\Policies;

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
        return $person->user_id === $user->id || $person->home->isFamily($user) || $person->memorial?->isFamily($user) === true;
    }

    public function update(User $user, Person $person): bool
    {
        return $person->user_id === $user->id || $this->looksAfter($user, $person);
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
        return $this->isUnclaimed($person) && $person->home->isFamily($user)
            && $person->home->people()->where('user_id', $user->id)->doesntExist();
    }

    /** Send a link to join as this person. */
    public function invite(User $user, Person $person): bool
    {
        return $this->isUnclaimed($person) && $person->home->takesMembers() && $person->home->isFamily($user);
    }

    /** Make a memorial page for someone who has passed away. */
    public function makePage(User $user, Person $person): bool
    {
        return ! $person->is_living && $person->memorial_id === null && $person->home->isFamily($user);
    }

    /** Give the entry a page the user already looks after. */
    public function connectPage(User $user, Person $person, ?Memorial $memorial = null): bool
    {
        return ! $person->is_living && $person->memorial_id === null && $this->looksAfter($user, $person)
            && ($memorial === null || ($memorial->owner_id === $user->id && $memorial->notable_field === null && ! $memorial->isOwnPageWhileAlive()));
    }

    private function isUnclaimed(Person $person): bool
    {
        return $person->is_living && $person->user_id === null && $person->memorial_id === null;
    }

    private function looksAfter(User $user, Person $person): bool
    {
        return $person->home->owner_id === $user->id || ($person->added_by === $user->id && $person->home->isFamily($user));
    }
}
