<?php

namespace App\Http\Controllers;

use App\Actions\JoinTrees;
use App\Livewire\FamilyManager;
use App\Models\Memorial;
use App\Models\Person;
use App\Models\PersonMergeRequest;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;

/** Joining two families' trees in a person who is in both. Plain forms, so it works without a script. */
class JoinTreesController extends Controller
{
    /** A link for WhatsApp to the owner of another family's tree. We send nothing ourselves. */
    public function ask(Request $request, Person $person, JoinTrees $join): RedirectResponse
    {
        abort_if(Gate::denies('joinTrees', $person), 404);
        $user = $this->user($request);
        if (! RateLimiter::attempt('join-trees:'.$user->id, FamilyManager::INVITES_PER_HOUR, fn () => true, 3600)) {
            return back()->withErrors(['join' => __('family.invite_too_many')]);
        }

        return redirect()->route('people.show', $person)->with('join_url', route('trees.join', $join->ask($person, $user)));
    }

    /** Opened from WhatsApp. Until they sign in, only who sent it; the name of someone living never. */
    public function open(Request $request, string $token, JoinTrees $join): Response|RedirectResponse
    {
        $asked = PersonMergeRequest::usable($token);
        if ($asked === null) {
            return $this->closed();
        }
        $user = $request->user();
        if ($user === null) {
            $request->session()->put('url.intended', route('trees.join', $token));
        }

        $isLiving = $asked->person->isAlive();
        $isSender = $user !== null && $asked->person->home->owner_id === $user->id;
        $pages = $user === null || $isSender ? new Collection : $this->pages($user);
        $page = $pages->firstWhere('slug', $request->query('page')) ?? ($pages->count() === 1 ? $pages->first() : null);
        $people = $page === null || $user === null ? new Collection : $this->people($page, $asked->person, $isLiving, $user);
        $chosen = $people->firstWhere('slug', $request->query('person'));
        $answers = $request->session()->getOldInput('same');

        return response()->view('join.open', [
            'token' => $token,
            'sender' => $this->ownerName($asked->person->home),
            // Someone living is not named to anyone before their own yes.
            'person' => $isLiving || $user === null ? null : $asked->person,
            'isLiving' => $isLiving,
            'isSender' => $isSender,
            'pages' => $pages,
            'page' => $page,
            'people' => $people,
            'chosen' => $chosen,
            'questions' => $chosen === null ? [] : $join->questions($asked->person, $chosen, is_array($answers) ? $answers : []),
        ]);
    }

    /** "This is the same person", or "this is me". */
    public function choose(Request $request, string $token, JoinTrees $join): Response|RedirectResponse
    {
        $asked = PersonMergeRequest::usable($token);
        if ($asked === null) {
            return $this->closed();
        }
        $user = $this->user($request);
        abort_if($asked->person->home->owner_id === $user->id, 404);
        $slug = $request->input('person');
        $person = is_string($slug) ? Person::query()->with('home')->where('slug', $slug)->first() : null;
        abort_if($person === null || Gate::denies('answerJoin', $person), 404);

        $same = $request->input('same');
        $join->choose($asked, $person, $user, is_array($same) ? $same : []);

        return redirect()->route('people.show', $person)->with('status', __('join.answered'));
    }

    /** The two entries side by side, for the one who sent the link. */
    public function show(PersonMergeRequest $joining): View
    {
        abort_if(Gate::denies('decide', $joining), 404);
        $joining->loadMissing(['duplicate.home.owner', 'parts.person', 'parts.duplicate']);

        return view('join.decide', [
            'joining' => $joining,
            'pairs' => (new Collection([$joining]))->concat($joining->parts),
            'other' => $joining->duplicate === null ? '' : $this->ownerName($joining->duplicate->home),
        ]);
    }

    public function decide(Request $request, PersonMergeRequest $joining, JoinTrees $join): RedirectResponse
    {
        abort_if(Gate::denies('decide', $joining), 404);
        $request->validate(['answer' => ['required', 'in:yes,no']]);
        $yes = $request->input('answer') === 'yes';
        $join->decide($joining, $this->user($request), $yes);

        return $yes
            ? redirect()->route('memorials.family.tree', [$joining->person->home, 'person' => $joining->person->slug])->with('status', __('join.joined'))
            : redirect()->route('people.show', $joining->person)->with('status', __('join.declined'));
    }

    public function part(Request $request, PersonMergeRequest $joining, JoinTrees $join): RedirectResponse
    {
        abort_if(Gate::denies('part', $joining), 404);
        $user = $this->user($request);
        $mine = $joining->person->home->owner_id === $user->id ? $joining->person : $joining->duplicate;
        $join->part($joining, $user);

        return redirect()->route('people.show', $mine ?? abort(404))->with('status', __('join.parted'));
    }

    /** @return Collection<int, Memorial> the pages this person may answer for */
    private function pages(User $user): Collection
    {
        return $user->memorials()->whereNull('notable_field')->orderBy('name_bn')->get()->toBase();
    }

    /**
     * Who in this page's tree it can be, the likeliest first: the same name, a name that shares a
     * word, then the same years. For someone living only the one answering.
     *
     * @return Collection<int, Person>
     */
    private function people(Memorial $page, Person $asked, bool $isLiving, User $user): Collection
    {
        Person::ofPage($page);
        $words = fn (Person $person): array => array_values(array_filter(preg_split('/\s+/u', (string) \Normalizer::normalize($person->facts()->name_bn)) ?: []));
        $name = $words($asked);
        $born = $asked->facts()->birth_year;
        $died = $asked->facts()->death_year;

        return $page->people()->with(['home', 'memorial'])->when($isLiving, fn ($query) => $query->where('user_id', $user->id))->get()->toBase()
            ->filter(fn (Person $person): bool => $person->isAlive() === $isLiving
                && ($person->gender === null || $asked->gender === null || $person->gender === $asked->gender))
            ->sortBy(function (Person $person) use ($words, $name, $born, $died, $isLiving): array {
                $theirs = $words($person);
                $facts = $person->facts();

                return $isLiving ? [$person->id] : [
                    $theirs === $name ? 0 : 1,
                    -count(array_intersect($theirs, $name)),
                    ($died !== null && $facts->death_year === $died ? 0 : 1) + ($born !== null && $facts->birth_year === $born ? 0 : 1),
                    $facts->name_bn,
                    $person->id,
                ];
            })->values();
    }

    private function ownerName(Memorial $page): string
    {
        return filled($page->owner?->name) ? (string) $page->owner->name : (string) __('family.someone');
    }

    /** Used, old, taken back or never real: all look the same. */
    private function closed(): Response
    {
        return response()->view('family.join-closed', status: 404);
    }

    private function user(Request $request): User
    {
        return $request->user() ?? abort(404);
    }
}
