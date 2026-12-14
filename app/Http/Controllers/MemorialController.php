<?php

namespace App\Http\Controllers;

use App\Enums\MediaStatus;
use App\Enums\Visibility;
use App\Models\Memorial;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class MemorialController extends Controller
{
    /**
     * A memorial page. A page the visitor may not open answers "not found", never "forbidden",
     * so nobody can tell that a private page exists.
     */
    public function show(Request $request, Memorial $memorial): View
    {
        $key = $request->query('key');

        if (Gate::denies('view', [$memorial, is_string($key) ? $key : null])) {
            abort(404);
        }

        $memorial->load(['district', 'upazila', 'union']);

        return view('memorial', [
            'memorial' => $memorial,
            'media' => $memorial->media()->where('status', MediaStatus::Ready)->get(),
            'messages' => $memorial->messages()->approved()->get(),
            'circle' => $memorial->notable_field ? $memorial->notableCircle() : ['groups' => [], 'links' => []],
            'pageUrl' => $memorial->visibility === Visibility::Link
                ? route('memorials.show', [$memorial, 'key' => $memorial->link_token])
                : route('memorials.show', $memorial),
        ]);
    }

    public function create(): View
    {
        return view('memorial-editor', ['memorial' => null]);
    }

    /** Only the owner may edit; anyone else is told the page does not exist, as on show(). */
    public function edit(Memorial $memorial): View
    {
        if (Gate::denies('update', $memorial)) {
            abort(404);
        }

        return view('memorial-editor', ['memorial' => $memorial]);
    }
}
