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
        $memorials = Memorial::query()
            ->whereBelongsTo($request->user(), 'owner')
            ->withCount(['messages as pending_messages_count' => fn ($query) => $query->whereNull('approved_at')])
            ->latest('id')
            ->simplePaginate(50);

        return view('my-memorials', [
            'memorials' => $memorials,
            'hasOwnPage' => $request->user()?->ownPage()->exists() ?? false,
        ]);
    }
}
