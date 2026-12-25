<?php

namespace App\Http\Controllers;

use App\Enums\Audience;
use App\Enums\MediaStatus;
use App\Enums\MemberStatus;
use App\Enums\TransferKind;
use App\Enums\TransferStatus;
use App\Models\Memorial;
use App\Models\MemorialMember;
use App\Models\MemorialTransfer;
use App\Models\PersonMergeRequest;
use App\Models\RelativeRequest;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The pages the signed-in person looks after, whatever their visibility, and those they have joined. */
class MyMemorialsController extends Controller
{
    public function __invoke(Request $request): View
    {
        $user = $request->user();
        abort_if($user === null, 403);

        $memorials = Memorial::query()
            ->whereBelongsTo($user, 'owner')
            ->withCount([
                'messages as pending_messages_count' => fn ($query) => $query->whereNull('approved_at'),
                'members as pending_members_count' => fn ($query) => $query->where('status', MemberStatus::Pending),
                'media as waiting_media_count' => fn ($query) => $query->where('audience', Audience::Waiting)->where('status', MediaStatus::Ready),
                'stories as waiting_stories_count' => fn ($query) => $query->where('audience', Audience::Waiting),
            ])
            ->latest('id')
            ->simplePaginate(50);

        $stillInFamily = fn ($query) => $query->whereHas('members', fn ($member) => $member->active()->whereBelongsTo($user));

        return view('my-memorials', [
            'memorials' => $memorials,
            'needsPassword' => $user->password === null,
            'hasOwnPage' => $user->ownPage()->exists(),
            // Own pages that named this person's confirmed phone as an heir: names only.
            'heirOf' => Memorial::query()->reportableBy($user)->whereNot('owner_id', $user->id)->orderBy('name_bn')->pluck('name_bn'),
            // Pages someone would like to give them.
            'offers' => MemorialTransfer::query()->live()->offeredTo($user)->with(['memorial', 'from'])->latest('id')->get(),
            // Members who have asked an admin for one of their pages.
            'requests' => MemorialTransfer::query()->live()->where('kind', TransferKind::Request)
                ->whereHas('memorial', fn ($query) => $query->whereBelongsTo($user, 'owner'))->with('memorial.members')->get(),
            // Another family chose who is the same person in both trees; this owner decides.
            'joinings' => config('features.family_tree') ? PersonMergeRequest::query()->waitingFor($user)->with('person')->orderBy('id')->get() : [],
            // A relative typed this person's number and asks how the two are related.
            'relativeAsks' => config('features.family_tree') ? RelativeRequest::query()->waitingFor($user)->with('asker')->orderBy('id')->get() : [],
            // An admin moved a page of theirs in the last 30 days: said here too, for those without an email.
            'moved' => MemorialTransfer::query()->whereIn('kind', [TransferKind::Admin, TransferKind::Request])
                ->where('status', TransferStatus::Accepted)->where('from_user_id', $user->id)->whereNotNull('to_user_id')
                ->where('decided_at', '>', now()->subDays(30))->whereHas('memorial', $stillInFamily)->with('memorial')->get(),
            // Their request for a page was not approved, and they have not asked again.
            'declined' => MemorialTransfer::query()->where('kind', TransferKind::Request)
                ->where('status', TransferStatus::Declined)->where('to_user_id', $user->id)
                ->where('decided_at', '>', now()->subDays(30))->whereHas('memorial', $stillInFamily)
                ->whereDoesntHave('memorial.transfers', fn ($query) => $query->live()->where('kind', TransferKind::Request)->where('to_user_id', $user->id))
                ->with('memorial')->latest('id')->get()->unique('memorial_id'),
            // Pages, and trees of a living person's own page (Memorial::isTreeMember()).
            'joined' => MemorialMember::query()->active()->whereBelongsTo($user)
                ->whereHas('memorial', fn ($query) => $query->whereNull('notable_field')
                    ->when(! config('features.family_tree'), fn ($pages) => $pages->where(fn ($page) => $page->whereNull('subject_user_id')->orWhere('is_living', false))))
                ->with('memorial')->latest('id')->get(),
        ]);
    }
}
