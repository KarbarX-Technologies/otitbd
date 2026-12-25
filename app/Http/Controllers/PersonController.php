<?php

namespace App\Http\Controllers;

use App\Actions\RemovePerson;
use App\Enums\Gender;
use App\Enums\JoinStatus;
use App\Livewire\FamilyManager;
use App\Models\FamilyLink;
use App\Models\Memorial;
use App\Models\MemorialInvite;
use App\Models\Person;
use App\Models\PersonMergeRequest;
use App\Models\User;
use App\Support\FamilyTree;
use App\Support\PersonFacts;
use App\Support\PersonWords;
use App\Support\Phone;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** One entry in the tree, for the family that looks after it. To anyone else it does not exist. */
class PersonController extends Controller
{
    public function show(Request $request, Person $person, RemovePerson $remove): View
    {
        $this->allow('view', $person);
        $tree = FamilyTree::open($this->pageFor($this->user($request), $person), $request->user());
        $links = FamilyLink::query()->touching([$person->id])->with(['from', 'to'])->get();

        return view('tree.person', [
            'person' => $person,
            'tree' => $tree,
            'words' => new PersonWords($tree, []),
            'label' => $tree->people->has($person->id) ? $tree->labels($person)[$person->id] : '',
            'pages' => Gate::allows('connectPage', $person) ? $this->freePages($this->user($request)) : new Collection,
            'joins' => PersonMergeRequest::query()->touching([$person->id])->whereIn('status', [JoinStatus::Sent, JoinStatus::Chosen, JoinStatus::Joined])
                ->with(['person.home.owner', 'duplicate.home.owner'])->orderBy('id')->get()
                ->filter(fn (PersonMergeRequest $join): bool => Gate::allows('part', $join)
                    && ($join->status !== JoinStatus::Sent || $join->expires_at?->isFuture() === true)),
            'linkCount' => $links->count(),
            'keepsPlace' => Gate::allows('remove', $person) && $remove->keepsPlace($person),
            'otherPages' => $links->filter(fn (FamilyLink $link): bool => $link->from->home_memorial_id !== $link->to->home_memorial_id && Gate::allows('unlink', [$person, $link])),
        ]);
    }

    public function edit(Person $person): View
    {
        $this->allow('update', $person);

        return view('tree.edit', ['person' => $person, 'facts' => $this->mayWriteFacts($person)]);
    }

    public function update(Request $request, Person $person): RedirectResponse
    {
        $this->allow('update', $person);

        if ($person->memorial_id !== null) {
            $changes = [];
        } elseif ($this->mayWriteFacts($person)) {
            $changes = PersonFacts::from($request);
        } else {
            $changes = $request->validate(['name_bn' => ['required', 'string', 'max:120']], [
                'name_bn.required' => __('tree.errors.name'), 'name_bn.max' => __('admin.memorial.too_long'),
            ]);
        }
        $request->validate(['gender' => ['nullable', Rule::enum(Gender::class)]]);
        if ($request->filled('gender')) {
            $changes['gender'] = $request->input('gender');
        }
        DB::transaction(function () use ($person, $changes): void {
            $person->update($changes);
            $person->tellSpouses();
        });

        return redirect()->route('people.show', $person)->with('status', __('tree.saved'));
    }

    /** The number the whole family may call. */
    public function phone(Request $request, Person $person): View
    {
        $this->allow('changePhone', $person);

        return view('tree.phone', [
            'person' => $person,
            'phone' => $this->user($request)->can('seePhone', $person) ? $person->phone : null,
            'hasPhone' => $person->phone !== null,
            'asksYear' => $this->lacksYear($person),
        ]);
    }

    public function savePhone(Request $request, Person $person): RedirectResponse
    {
        $this->allow('changePhone', $person);

        if ($this->lacksYear($person)) {
            $person->birth_year = PersonFacts::year($request, 'birth_year')
                ?? throw ValidationException::withMessages(['birth_year' => __('tree.errors.year')]);
            $person->birth_about = $request->boolean('birth_about');
        }
        if (! $person->mayHavePhone()) {
            throw ValidationException::withMessages(['birth_year' => __('tree.phone_adults')]);
        }
        $typed = $request->input('phone');
        $person->phone = Phone::toE164(is_string($typed) ? $typed : '')
            ?? throw ValidationException::withMessages(['phone' => __('auth.phone_invalid')]);
        $person->save();

        return $this->toTree($person, __('tree.phone_saved'));
    }

    public function removePhone(Person $person): RedirectResponse
    {
        $this->allow('changePhone', $person);
        $person->update(['phone' => null]);

        return $this->toTree($person, __('tree.phone_removed'));
    }

    public function destroy(Request $request, Person $person, RemovePerson $remove): RedirectResponse
    {
        $this->allow('remove', $person);
        $page = $person->home;
        $remove->handle($person);

        return $page->isTreeFamily($this->user($request))
            ? redirect()->route('memorials.family', $page)->with('status', __('tree.removed'))
            : redirect()->route('my.memorials')->with('status', __('tree.removed'));
    }

    /** "এটি আমি" */
    public function claim(Request $request, Person $person): RedirectResponse
    {
        $this->allow('claim', $person);
        $person->claimFor($this->user($request));

        return redirect()->route('memorials.family', [$person->home, 'person' => $person->slug]);
    }

    /** A mis-tap, or the owner sees that it is someone else. */
    public function unclaim(Person $person): RedirectResponse
    {
        $this->allow('unclaim', $person);
        $person->update(['user_id' => null]);

        return Gate::allows('view', $person) ? redirect()->route('people.show', $person) : redirect()->route('my.memorials');
    }

    /** A link for WhatsApp to join the page as this person. We send nothing ourselves. */
    public function invite(Request $request, Person $person): RedirectResponse
    {
        $this->allow('invite', $person);
        $user = $this->user($request);
        if (! RateLimiter::attempt('family-invite:'.$user->id, FamilyManager::INVITES_PER_HOUR, fn () => true, 3600)) {
            return back()->withErrors(['invite' => __('family.invite_too_many')]);
        }

        return redirect()->route('people.show', $person)
            ->with('invite_url', route('family.join', MemorialInvite::issue($person->home, $user, $person)));
    }

    /** Give the entry a page the user already looks after, which has no tree of its own yet. */
    public function connect(Request $request, Person $person): RedirectResponse
    {
        $this->allow('connectPage', $person);
        $page = $this->freePages($this->user($request))->firstWhere('slug', $request->input('page'));
        if ($page === null) {
            return back()->withErrors(['page' => __('tree.connect_choose')]);
        }
        $this->allow('connectPage', $person, $page);

        DB::transaction(function () use ($person, $page): void {
            Memorial::query()->lockForUpdate()->findOrFail($page->id);
            // The page's own lone entry gives way to the one that is already in this tree.
            Person::query()->where('memorial_id', $page->id)->get()->each(fn (Person $lone) => $lone->delete());
            $person->update(['memorial_id' => $page->id, 'is_living' => $page->is_living]);
        });

        return redirect()->route('people.show', $person)->with('status', __('tree.connected'));
    }

    /** Two pages joined by one owner may part again; either page's owner can do it. */
    public function unlink(Person $person, FamilyLink $link): RedirectResponse
    {
        $this->allow('unlink', $person, $link);
        $link->delete();

        return redirect()->route('people.show', $person)->with('status', __('tree.unlinked'));
    }

    private function allow(string $what, Person $person, Memorial|FamilyLink|null $with = null): void
    {
        abort_if(Gate::denies($what, $with === null ? $person : [$person, $with]), 404);
    }

    /** Their year of birth is not written yet, and there is no page of their own that should say it. */
    private function lacksYear(Person $person): bool
    {
        return $person->memorial_id === null && $person->birth_year === null;
    }

    /** Back to them in the whole tree; someone who has left the family goes to their own pages. */
    private function toTree(Person $person, string $status): RedirectResponse
    {
        return ($person->home->isTreeFamily(request()->user())
            ? redirect()->route('memorials.family.tree', [$person->home, 'person' => $person->slug])
            : redirect()->route('my.memorials'))->with('status', $status);
    }

    private function mayWriteFacts(Person $person): bool
    {
        return $person->memorial_id === null && Gate::allows('updateFacts', $person);
    }

    private function user(Request $request): User
    {
        return $request->user() ?? abort(404);
    }

    /** The page whose family the user is in: where the person was added, or else the person's own. */
    private function pageFor(User $user, Person $person): Memorial
    {
        return ! $person->home->isTreeFamily($user) && $person->memorial?->isTreeFamily($user) === true ? $person->memorial : $person->home;
    }

    /** @return Collection<int, Memorial> */
    private function freePages(User $user): Collection
    {
        return $user->memorials()->whereNull('notable_field')->where('is_living', false)
            ->whereDoesntHave('people', fn ($people) => $people->whereColumn('people.memorial_id', '!=', 'people.home_memorial_id')->orWhereNull('people.memorial_id'))
            ->whereNotIn('id', Person::query()->whereNotNull('memorial_id')
                ->where(fn ($query) => $query->whereColumn('home_memorial_id', '!=', 'memorial_id')
                    ->orWhereIn('id', FamilyLink::query()->select('from_person_id'))->orWhereIn('id', FamilyLink::query()->select('to_person_id')))
                ->select('memorial_id'))
            ->orderBy('name_bn')->get()->toBase();
    }
}
