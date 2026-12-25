<?php

namespace App\Http\Controllers;

use App\Models\Person;
use App\Models\RelativeRequest;
use App\Models\User;
use App\Support\FamilyTree;
use App\Support\Phone;
use App\Support\RelativeSearch;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Type a name and see how that person is related to you. What is typed is never kept. */
class FindRelativeController extends Controller
{
    public function index(Request $request): View
    {
        $user = $this->user($request);
        $agreed = RelativeRequest::query()->agreedWith($user)->with(['asker', 'asked'])->latest('answered_at')->get();
        $search = $agreed->isEmpty() ? null : new RelativeSearch($user);

        return view('find.index', [
            'typed' => null, 'found' => [], 'knowsYou' => true, 'isShort' => false,
            // The number and the day, never what became of it.
            'asked' => RelativeRequest::query()->openFor($user)->latest('id')->get()->map(fn (RelativeRequest $open): array => ['id' => $open->id, 'phone' => Phone::local((string) $open->phone)]),
            'agreed' => $agreed->map(fn (RelativeRequest $pair): array => ['id' => $pair->id, 'row' => ($other = $pair->other($user)) === null ? null : $search?->rowOf($other)]),
        ]);
    }

    public function search(Request $request): View
    {
        $typed = $request->input('name');
        $typed = is_string($typed) ? mb_substr(trim($typed), 0, 120) : '';
        // No letter and several digits: a number, not a name.
        if (preg_match('/\p{L}/u', $typed) !== 1 && preg_match_all('/\p{Nd}/u', $typed) > 2) {
            return $this->byPhone($this->user($request), $typed);
        }
        // Letters, not signs: "কি" is one letter.
        $isShort = preg_match_all('/\p{L}/u', $typed) < RelativeSearch::LETTERS;
        $search = $isShort ? null : new RelativeSearch($this->user($request));

        return view('find.index', ['typed' => $typed, 'found' => $search?->named($typed) ?? [], 'knowsYou' => $search?->knowsYou() ?? true, 'isShort' => $isShort]);
    }

    /** Shows whom a tree already names with this number. For any other number it offers to ask, and says nothing of whose it is. */
    private function byPhone(User $user, string $typed): View
    {
        $phone = Phone::toE164($typed);
        [$row, $knowsYou] = [null, true];
        if ($phone !== null) {
            $search = new RelativeSearch($user);
            [$row, $knowsYou] = [$search->withPhone($phone), $search->knowsYou()];
        }

        return view('find.index', [
            'typed' => $typed, 'found' => $row === null ? [] : [$row], 'knowsYou' => $knowsYou, 'isShort' => false,
            'isBadNumber' => $phone === null, 'phone' => $phone,
            'whyNotAsk' => $phone !== null && $phone === $user->phone ? 'self' : $user->whyNotAsk(),
            'yourName' => $user->nameForRelatives(), 'yourPhone' => $user->phone === null ? '' : Phone::local($user->phone),
        ]);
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
