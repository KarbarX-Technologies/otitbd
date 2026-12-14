<?php

namespace App\Http\Controllers;

use App\Models\Memorial;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The pages the signed-in person looks after, whatever their visibility. */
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
        ]);
    }
}
