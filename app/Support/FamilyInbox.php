<?php

namespace App\Support;

use App\Enums\Audience;
use App\Enums\JoinStatus;
use App\Enums\MediaStatus;
use App\Enums\TransferKind;
use App\Models\Memorial;
use App\Models\PersonMergeRequest;
use App\Notifications\FamilyWaiting;

/** What a page's family has waiting for its owner, and the one email about it. */
class FamilyInbox
{
    public static function waiting(Memorial $memorial): int
    {
        return $memorial->members()->pending()->count()
            + $memorial->media()->where('audience', Audience::Waiting)->whereIn('status', [MediaStatus::Processing, MediaStatus::Ready])->count()
            + $memorial->stories()->where('audience', Audience::Waiting)->count()
            + $memorial->transfers()->live()->where('kind', TransferKind::Request)->whereNull('owner_answer')->count()
            + PersonMergeRequest::query()->where('status', JoinStatus::Chosen)->whereNull('part_of_id')
                ->whereHas('person', fn ($person) => $person->where('home_memorial_id', $memorial->id))->count();
    }

    /**
     * Call after something new starts to wait. Only the first of a batch sends an email, except
     * when a member asks for the page itself: its owner must always hear of that ($always).
     */
    public static function tellOwner(Memorial $memorial, bool $always = false): void
    {
        $owner = $memorial->owner;
        if ($owner === null || $owner->email === null || $owner->email_verified_at === null || (! $always && self::waiting($memorial) !== 1)) {
            return;
        }

        $owner->notify((new FamilyWaiting)->locale(app()->getLocale()));
    }
}
