<?php

namespace App\Policies;

use App\Models\Occasion;
use App\Models\User;

/** A guest list is for the person who made it and nobody else, not even an admin. */
class OccasionPolicy
{
    /** Open and change it, while still family of the page whose tree it is picked from. */
    public function view(User $user, Occasion $occasion): bool
    {
        return $occasion->user_id === $user->id && $occasion->memorial->isTreeFamily($user);
    }

    public function delete(User $user, Occasion $occasion): bool
    {
        return $occasion->user_id === $user->id;
    }
}
