<?php

namespace App\Http\Controllers;

use App\Enums\TransferKind;
use App\Models\Memorial;
use App\Models\MemorialMember;
use App\Models\MemorialTransfer;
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
            ->withCount(['messages as pending_messages_count' => fn ($query) => $query->whereNull('approved_at')])
            ->latest('id')
            ->simplePaginate(50);

        return view('my-memorials', [
            'memorials' => $memorials,
            'hasOwnPage' => $user->ownPage()->exists(),
            // Own pages that named this person's confirmed phone as an heir: names only.
            'heirOf' => Memorial::query()->reportableBy($user)->whereNot('owner_id', $user->id)->orderBy('name_bn')->pluck('name_bn'),
            // Pages someone would like to give them.
            'offers' => MemorialTransfer::query()->live()->offeredTo($user)->with(['memorial', 'from'])->latest('id')->get(),
            // Members who have asked an admin for one of their pages.
            'requests' => MemorialTransfer::query()->live()->where('kind', TransferKind::Request)
                ->whereHas('memorial', fn ($query) => $query->whereBelongsTo($user, 'owner'))->with('memorial.members')->get(),
            // The pages Memorial::hasActiveMember() lets them into.
            'joined' => MemorialMember::query()->active()->whereBelongsTo($user)
                ->whereHas('memorial', fn ($query) => $query->whereNull('notable_field')
                    ->where(fn ($page) => $page->whereNull('subject_user_id')->orWhere('is_living', false)))
                ->with('memorial')->latest('id')->get(),
        ]);
    }
}
