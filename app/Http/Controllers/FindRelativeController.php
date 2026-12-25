<?php

namespace App\Http\Controllers;

use App\Models\Person;
use App\Models\User;
use App\Support\FamilyTree;
use App\Support\RelativeSearch;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Type a name and see how that person is related to you. What is typed is never kept. */
class FindRelativeController extends Controller
{
    public function index(): View
    {
        return view('find.index', ['typed' => null, 'found' => [], 'knowsYou' => true, 'isShort' => false]);
    }

    public function search(Request $request): View
    {
        $typed = $request->input('name');
        $typed = is_string($typed) ? mb_substr(trim($typed), 0, 120) : '';
        // Letters, not signs: "কি" is one letter.
        $isShort = preg_match_all('/\p{L}/u', $typed) < RelativeSearch::LETTERS;
        $search = $isShort ? null : new RelativeSearch($this->user($request));

        return view('find.index', ['typed' => $typed, 'found' => $search?->named($typed) ?? [], 'knowsYou' => $search?->knowsYou() ?? true, 'isShort' => $isShort]);
    }

    /** The people between the two, one after the other. */
    public function way(Request $request, string $slug): View
    {
        $user = $this->user($request);
        $way = (new RelativeSearch($user))->wayTo($slug);
        abort_if($way === null, 404);

        // Their place in the drawn tree, for those who are in it.
        $first = $way[0]['person'] ?? null;
        $tree = $first === null ? null : FamilyTree::open($first->home, $user);
        $links = array_map(fn (?array $step): ?string => match (true) {
            $step === null => null,
            $tree?->people->has($step['person']->id) === true => $tree->url('memorials.family.tree', ['person' => $step['person']->slug]),
            $user->can('view', $step['person']) => route('people.show', $step['person']),
            default => null,
        }, $way);

        return view('find.way', ['way' => $way, 'links' => $links]);
    }

    /** Let relatives in joined families find me by name, or stop it. Only the person themselves can. */
    public function allow(Request $request): RedirectResponse
    {
        $user = $this->user($request);
        $isOn = $request->boolean('allow');
        if (! $isOn || $user->whyNotFindable() === null) {
            $user->forceFill(['findable_at' => $isOn ? now() : null])->save();
        }

        return redirect()->to(route('account.edit').'#findable');
    }

    private function user(Request $request): User
    {
        return $request->user() ?? abort(404);
    }
}
