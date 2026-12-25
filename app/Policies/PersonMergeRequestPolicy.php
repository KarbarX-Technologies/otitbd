<?php

namespace App\Policies;

use App\Enums\JoinStatus;
use App\Models\PersonMergeRequest;
use App\Models\User;

/** Joining two families' trees concerns the two pages' owners, and nobody else. */
class PersonMergeRequestPolicy
{
    /** Say yes or no to the entry the other family chose: whoever looks after the page the link came from. */
    public function decide(User $user, PersonMergeRequest $request): bool
    {
        return $request->part_of_id === null && $request->status === JoinStatus::Chosen && $request->person->home->owner_id === $user->id;
    }

    /** Take the trees apart, or take back a link or an answer: either owner. */
    public function part(User $user, PersonMergeRequest $request): bool
    {
        return in_array($request->status, [JoinStatus::Sent, JoinStatus::Chosen, JoinStatus::Joined], true)
            && in_array($user->id, [$request->person->home->owner_id, $request->duplicate?->home->owner_id], true);
    }
}
