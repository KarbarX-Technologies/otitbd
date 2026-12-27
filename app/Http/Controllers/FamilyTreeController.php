<?php

namespace App\Http\Controllers;

use App\Actions\AddRelative;
use App\Enums\KinWords;
use App\Enums\Relation;
use App\Models\Memorial;
use App\Models\Occasion;
use App\Models\Person;
use App\Support\FamilyBracket;
use App\Support\FamilyTree;
use App\Support\PersonFacts;
use App\Support\PersonWords;
use App\Support\TreeLayout;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Looking at a page's family and adding to it. Plain links and forms, so it works without a script. */
class FamilyTreeController extends Controller
{
    /** From the menu: the only tree straight away, a choice of several, or how to start one. */
    public function mine(Request $request): View|RedirectResponse
    {
        $user = $request->user();
        abort_if($user === null, 404);
        $pages = Memorial::query()->treeFamilyOf($user)->whereNotNull('owner_id')->whereNull('notable_field')->orderBy('name_bn')->get();

        if ($pages->count() !== 1) {
            return view('tree.mine', ['pages' => $pages, 'opens' => $user->kin_words === null ? 'memorials.family' : 'memorials.family.tree']);
        }

        // The questions a member is asked once are on the page of the close family.
        $tree = $this->tree($request, $pages->sole());
        $isAsked = $user->kin_words === null || $this->asksSide($tree);

        return redirect()->route($isAsked || ! $tree->hasRelatives() ? 'memorials.family' : 'memorials.family.tree', $pages->sole());
    }

    /** Parents, spouses, children, brothers and sisters of one person, who stands in the middle. */
    public function show(Request $request, Memorial $memorial): View
    {
        $tree = $this->tree($request, $memorial);
        $middle = $this->person($request, $tree, 'person');

        return view('tree.show', [
            'tree' => $tree,
            'middle' => $middle,
            'words' => new PersonWords($tree, $tree->labels($middle)),
            'canAdd' => $tree->homeFor($middle) !== null,
            'sharedParent' => $tree->parentsOf($middle)->first(fn (Person $parent): bool => $tree->homeFor($parent) !== null),
            'asksWords' => $tree->isFamily() && $tree->viewer !== null && $tree->viewer->kin_words === null,
            'asksSide' => $this->asksSide($tree),
        ]);
    }

    /**
     * Focus on one person by default. The overview can show everyone or just their descendants.
     * "top" keeps the chosen side of the family for the generation directory.
     * A tree with nobody else in it yet starts on the page of the close family.
     */
    public function whole(Request $request, Memorial $memorial): View|RedirectResponse
    {
        $tree = $this->tree($request, $memorial);
        $isChosen = filled($request->query('person'));
        if (! $isChosen && ! $tree->hasRelatives()) {
            return redirect()->to($tree->url('memorials.family'));
        }
        $root = $this->person($request, $tree, 'person');
        $chosen = $isChosen ? $root : $tree->you ?? $root;
        $top = $request->query('top');
        $layout = new TreeLayout($tree, $chosen, is_string($top) ? $tree->find($top) : null);
        $mode = $request->query('mode');
        $overview = in_array($mode, ['whole', 'descendants'], true);
        $typed = $this->typed($request);

        return view($request->header('X-Tree-Search') === 'results' ? 'tree.results' : 'tree.whole', [
            'tree' => $tree,
            'typed' => $typed,
            'found' => $tree->named($typed),
            'chosen' => $chosen,
            'layout' => $layout,
            'words' => new PersonWords($tree, $tree->labels($tree->root ?? $chosen)),
            'canAdd' => $tree->homeFor($chosen) !== null,
            'invitations' => $tree->viewer?->invitationsOf($chosen) ?? new Collection,
            'overview' => $overview,
            'descendants' => $mode === 'descendants',
        ]);
    }

    /** Two families at once: a couple in the middle, the family of each on their own side. "with" is which partner, "list" a guest list to pick for. */
    public function both(Request $request, Memorial $memorial): View
    {
        $tree = $this->tree($request, $memorial);
        $list = $this->guestList($request, $memorial);
        $chosen = $this->person($request, $tree, 'person');
        if ($list !== null && ! filled($request->query('person'))) {
            // Guests are picked starting from one's own relatives.
            $chosen = $tree->you ?? $chosen;
        }
        $with = $request->query('with');
        $typed = $this->typed($request);

        return view($request->header('X-Tree-Search') === 'results' ? 'tree.results' : 'tree.both', [
            'tree' => $tree,
            'typed' => $typed,
            'found' => $tree->named($typed),
            'chosen' => $chosen,
            'bracket' => new FamilyBracket($tree, $chosen, is_string($with) ? $tree->find($with) : null, $list),
            'guestCount' => $list === null ? 0 : $tree->people->only($list->guests->pluck('person_id')->all())->count(),
            'words' => new PersonWords($tree, $tree->labels($tree->root ?? $chosen)),
            'canAdd' => $tree->homeFor($chosen) !== null,
            'invitations' => $tree->viewer?->invitationsOf($chosen, $list) ?? new Collection,
        ]);
    }

    public function add(Request $request, Memorial $memorial): View
    {
        $tree = $this->tree($request, $memorial);
        $to = $this->person($request, $tree, 'to');
        abort_if($tree->homeFor($to) === null, 404);

        $chosen = Relation::tryFrom((string) $request->query('as'));
        if ($chosen === Relation::Spouse) {
            $chosen = $to->gender === null ? null : Relation::partnersFor($to->gender)[0];
        }

        return view('tree.add', [
            'tree' => $tree,
            'to' => $to,
            'relations' => $this->possible($tree, $to),
            'chosen' => $chosen,
            'partners' => $tree->partnersOf($to)->reject($tree->isFromJoinedFamily(...))->values(),
            'parents' => $tree->parentsOf($to),
            'parentChoices' => $this->parentChoices($tree, $to),
            'pages' => $this->ownPages($tree),
            'inTree' => $this->inTree($tree, $to),
            'labels' => $tree->labels($to),
        ]);
    }

    public function store(Request $request, Memorial $memorial, AddRelative $add): RedirectResponse
    {
        $tree = $this->tree($request, $memorial);
        $to = $this->person($request, $tree, 'to');
        $home = $tree->homeFor($to);
        $user = $request->user();
        abort_if($home === null || $user === null, 404);

        $request->validate(['relation' => ['required', Rule::enum(Relation::class)]], ['relation.*' => __('tree.errors.relation')]);
        $relation = Relation::from((string) $request->input('relation'));
        $parents = null;
        if ($relation->isSibling()) {
            $choices = $this->parentChoices($tree, $to);
            $request->validate(['parents' => ['nullable', Rule::in(array_keys($choices))]], ['parents' => __('tree.errors.parents')]);
            $parents = $choices[(string) $request->input('parents')] ?? null;
        }
        $known = null;
        if ($relation->isPartner() && $request->filled('in_tree')) {
            $known = $this->inTree($tree, $to)->firstWhere('slug', $request->input('in_tree'))
                ?? throw ValidationException::withMessages(['in_tree' => __('tree.errors.in_tree')]);
        }
        $page = $this->ownPages($tree)->firstWhere('slug', $request->input('page'));
        $otherParent = $tree->partnersOf($to)->reject($tree->isFromJoinedFamily(...))->firstWhere('slug', $request->input('other_parent'));

        $add->handle($tree, $home, $to, $relation,
            $known ?? ($page !== null ? Person::ofPage($page) : PersonFacts::from($request)), $user, $otherParent, $request->boolean('married'), $parents);

        return redirect()->to($tree->url('memorials.family', ['person' => $to->slug]))->with('status', __('tree.added'));
    }

    /** All the children of one person: several at once, and who is older. */
    public function children(Request $request, Memorial $memorial): View
    {
        $tree = $this->tree($request, $memorial);
        $parent = $this->person($request, $tree, 'to');
        abort_if($tree->homeFor($parent) === null, 404);
        $key = $request->query('key');

        return view('tree.children', ['tree' => $tree, 'parent' => $parent, 'linkKey' => is_string($key) ? $key : null]);
    }

    /** দাদা or ঠাকুরদা: asked once, changeable on the tree page. */
    public function words(Request $request): RedirectResponse
    {
        $request->validate(['kin_words' => ['required', Rule::enum(KinWords::class)]]);
        $request->user()?->forceFill(['kin_words' => $request->input('kin_words')])->save();

        return back();
    }

    /** A new member answers the one question about their mother's side; it is not asked again. */
    public function side(Request $request, Memorial $memorial): RedirectResponse
    {
        $tree = $this->tree($request, $memorial);
        abort_if($tree->viewer === null || ! $tree->isFamily(), 404);

        $memorial->members()->active()->where('user_id', $tree->viewer->id)->update(['asked_side_at' => now()]);
        if (! $request->boolean('yes') || $tree->you === null) {
            return redirect()->to($tree->url('memorials.family'));
        }

        $mother = $tree->parentsOf($tree->you)->first(fn (Person $parent): bool => $parent->gender?->value === 'female');

        return redirect()->to($tree->url('memorials.family.add', $mother === null
            ? ['to' => $tree->you->slug, 'as' => 'mother']
            : ['to' => $mother->slug, 'as' => 'father']));
    }

    /**
     * The tree this visitor may see, or "not found": a page they may not open, a page with no
     * tree, and one with nobody they may see all look the same.
     */
    private function tree(Request $request, Memorial $memorial): FamilyTree
    {
        $key = $request->input('key');
        abort_if(Gate::denies('viewTree', [$memorial, is_string($key) ? $key : null]), 404);

        $user = $request->user();
        $root = $user !== null && $user->can('growTree', $memorial) ? Person::ofPage($memorial) : null;
        $tree = FamilyTree::open($memorial, $user, $root?->wasRecentlyCreated ? null : $root);
        abort_if($tree->root === null || (! $tree->isFamily() && ! $tree->hasRelatives()), 404);

        return $tree;
    }

    /** The guest list being filled in this tree. Someone else's, or one of another page, is not found. */
    private function guestList(Request $request, Memorial $memorial): ?Occasion
    {
        $slug = $request->query('list');
        if ($slug === null) {
            return null;
        }
        $list = is_string($slug) ? $memorial->occasions()->with('guests')->where('slug', $slug)->first() : null;
        abort_if($list === null || Gate::denies('view', $list), 404);

        return $list;
    }

    /** The person the address names, or the page's own; someone this visitor may not see is not found. */
    private function person(Request $request, FamilyTree $tree, string $field): Person
    {
        $slug = $request->input($field);
        $person = is_string($slug) && $slug !== '' ? $tree->find($slug) : $tree->root;
        abort_if($person === null, 404);

        return $person;
    }

    /** The name being looked for. */
    private function typed(Request $request): string
    {
        $typed = $request->query('q');

        return is_string($typed) ? mb_substr(trim($typed), 0, 120) : '';
    }

    /** @return list<Relation> */
    private function possible(FamilyTree $tree, Person $to): array
    {
        $parents = $tree->parentsOf($to);

        return array_values(array_filter(Relation::cases(), fn (Relation $relation): bool => match (true) {
            $relation->isParent() => $parents->count() < 2 && ! $parents->contains(fn (Person $parent): bool => $parent->gender === $relation->gender(null)),
            $relation->isPartner() => in_array($relation, Relation::partnersFor($to->gender), true),
            $relation->isSibling() => $parents->contains(fn (Person $parent): bool => ! $tree->isFromJoinedFamily($parent)),
            default => true,
        }));
    }

    /**
     * People already in the tree whom this one may have married, by name: those of the same page,
     * or of a page the same owner looks after. Not their own line, brothers and sisters, someone
     * they are married to, or someone the word does not fit.
     *
     * @return Collection<int, Person>
     */
    private function inTree(FamilyTree $tree, Person $to): Collection
    {
        $not = [$to->id, ...$tree->siblingsOf($to)->pluck('id'), ...$tree->spousesOf($to)->pluck('id'), ...$this->line($to, $tree->parentsOf(...)), ...$this->line($to, $tree->childrenOf(...))];
        $owners = Memorial::query()->whereKey($tree->people->pluck('home_memorial_id')->unique()->all())->pluck('owner_id', 'id');
        $owner = $owners[$to->home_memorial_id] ?? null;

        return $tree->people->whereNotIn('id', $not)
            ->filter(fn (Person $person): bool => $tree->isInFamilyOf($person)
                && ($person->gender === null || $person->gender !== $to->gender)
                && (array_intersect($person->pageIds(), $to->pageIds()) !== [] || ($owner !== null && $owner === ($owners[$person->home_memorial_id] ?? null))))
            ->sortBy(fn (Person $person): array => [$tree->shown($person)->name, $person->id])->values();
    }

    /**
     * Everyone straight up or straight down from someone.
     *
     * @param  Closure(Person): Collection<int, Person>  $next
     * @return list<int>
     */
    private function line(Person $from, Closure $next): array
    {
        $found = [];
        $queue = [$from];
        while ($queue !== []) {
            foreach ($next(array_shift($queue)) as $person) {
                if (! in_array($person->id, $found, true)) {
                    $found[] = $person->id;
                    $queue[] = $person;
                }
            }
        }

        return $found;
    }

    /**
     * Who the parents of a new brother or sister can be: the same as this person's, which comes
     * first, or one of them with someone else they had a family with, or with nobody known.
     *
     * @return array<string, list<Person>> by the value the form sends
     */
    private function parentChoices(FamilyTree $tree, Person $to): array
    {
        $parents = $tree->parentsOf($to)->reject($tree->isFromJoinedFamily(...))->values();
        if ($parents->isEmpty()) {
            return [];
        }

        $sets = [$parents->all()];
        foreach ($parents as $parent) {
            foreach ($tree->partnersOf($parent)->reject($tree->isFromJoinedFamily(...))->whereNotIn('id', [$to->id, ...$parents->pluck('id')]) as $partner) {
                $sets[] = [$parent, $partner];
            }
        }
        foreach ($parents as $parent) {
            $sets[] = [$parent];
        }

        $choices = [];
        foreach ($sets as $set) {
            $choices[implode(',', array_map(fn (Person $parent): string => $parent->slug, $set))] ??= array_values($set);
        }

        return $choices;
    }

    /**
     * Pages the viewer looks after whose person is not in this tree yet. Only for the owner of
     * the open page: two pages are joined when one person looks after both.
     *
     * @return Collection<int, Memorial>
     */
    private function ownPages(FamilyTree $tree): Collection
    {
        if ($tree->viewer === null || $tree->page->owner_id !== $tree->viewer->id) {
            return new Collection;
        }

        return $tree->viewer->memorials()->whereNull('notable_field')->where('is_living', false)
            ->whereKeyNot($tree->people->pluck('memorial_id')->filter()->all())->orderBy('name_bn')->get()->toBase();
    }

    private function asksSide(FamilyTree $tree): bool
    {
        return $tree->you !== null && $tree->viewer !== null && $tree->page->takesTreeMembers()
            && $tree->page->members()->active()->whereNotNull('invited_by')->whereNull('asked_side_at')->where('user_id', $tree->viewer->id)->exists()
            && ! $tree->parentsOf($tree->you)->contains(fn (Person $parent): bool => $parent->gender?->value === 'female' && $tree->parentsOf($parent)->isNotEmpty());
    }
}
