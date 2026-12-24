<?php

namespace App\Http\Controllers;

use App\Models\Memorial;
use App\Models\Occasion;
use App\Models\OccasionGuest;
use App\Models\Person;
use App\Models\User;
use App\Support\FamilyTree;
use App\Support\PersonWords;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Private guest lists picked from a family tree. To anyone but their maker they do not exist. */
class OccasionController extends Controller
{
    /** The sides of the family in the order they are listed. */
    private const SIDES = ['father', 'mother', 'parent', 'husband', 'wife', 'spouse', 'own'];

    public function index(Request $request): View
    {
        $user = $this->user($request);
        $occasions = $user->occasions()->with(['memorial', 'guests'])->latest('id')->get();
        // One tree for each page, however many occasions it has.
        $trees = $occasions->filter(fn (Occasion $occasion): bool => $user->can('view', $occasion))->unique('memorial_id')
            ->mapWithKeys(fn (Occasion $occasion): array => [$occasion->memorial_id => FamilyTree::open($occasion->memorial, $user)]);

        return view('occasions.index', [
            'occasions' => $occasions,
            // No count for a list that can no longer be opened.
            'counts' => $occasions->filter(fn (Occasion $occasion): bool => $trees->has($occasion->memorial_id))
                ->mapWithKeys(fn (Occasion $occasion): array => [$occasion->id => $trees[$occasion->memorial_id]->people->only($occasion->guests->pluck('person_id')->all())->count()]),
            'canMake' => $this->pages($user)->isNotEmpty(),
        ]);
    }

    public function create(Request $request): View
    {
        $pages = $this->pages($this->user($request));
        abort_if($pages->isEmpty(), 404);

        return view('occasions.form', ['occasion' => null, 'pages' => $pages, 'page' => $pages->firstWhere('slug', $request->query('page')) ?? $pages->first()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $this->user($request);
        $page = $this->pages($user)->firstWhere('slug', $request->input('page'));
        abort_if($page === null, 404);
        $written = $this->written($request);
        if ($user->occasions()->count() >= Occasion::MAX_PER_USER) {
            throw ValidationException::withMessages(['name' => __('occasions.errors.full')]);
        }

        return $this->toTree($user->occasions()->create([...$written, 'memorial_id' => $page->id]));
    }

    public function show(Request $request, Occasion $occasion): View
    {
        $this->allow('view', $occasion);

        return view('occasions.show', $this->list($request, $occasion));
    }

    /** On paper, for the living only. Notes come along when asked for. */
    public function print(Request $request, Occasion $occasion): View
    {
        $this->allow('view', $occasion);

        $list = $this->list($request, $occasion, livingOnly: true);

        return view('occasions.print', [
            ...$list,
            'notes' => $request->boolean('notes') ? $list['rows']->map(fn (OccasionGuest $guest): ?string => $guest->note)->filter() : null,
        ]);
    }

    public function edit(Occasion $occasion): View
    {
        $this->allow('view', $occasion);

        return view('occasions.form', ['occasion' => $occasion, 'pages' => new Collection, 'page' => $occasion->memorial]);
    }

    public function update(Request $request, Occasion $occasion): RedirectResponse
    {
        $this->allow('view', $occasion);
        $occasion->update($this->written($request));

        return redirect()->route('occasions.show', $occasion)->with('status', __('occasions.saved'));
    }

    public function destroy(Occasion $occasion): RedirectResponse
    {
        $this->allow('delete', $occasion);
        $occasion->delete();

        return redirect()->route('occasions.index')->with('status', __('occasions.deleted'));
    }

    public function addGuest(Request $request, Occasion $occasion, Person $person): RedirectResponse
    {
        $this->allow('view', $occasion);
        $tree = FamilyTree::open($occasion->memorial, $this->user($request));
        $person = $tree->people->get($person->id);
        abort_if($person === null || ! $tree->mayInvite($person), 404);
        $occasion->guests()->firstOrCreate(['person_id' => $person->id]);

        return back();
    }

    /** The maker's own note about a guest, and whether they came. */
    public function updateGuest(Request $request, Occasion $occasion, Person $person): RedirectResponse
    {
        $this->allow('view', $occasion);
        $guest = $occasion->guests()->where('person_id', $person->id)->first();
        abort_if($guest === null || ! FamilyTree::open($occasion->memorial, $this->user($request))->people->has($person->id), 404);
        $back = route('occasions.show', $occasion).'#guest-'.$person->slug;
        $validator = Validator::make($request->only('guest_note'), ['guest_note' => ['nullable', 'string', 'max:500']], ['guest_note.*' => __('admin.memorial.too_long')]);
        if ($validator->fails()) {
            return redirect()->to($back)->withErrors($validator)->withInput([...$request->only('guest_note', 'came'), 'guest' => $person->slug]);
        }
        $guest->update(['note' => $request->input('guest_note'), 'came' => $request->boolean('came')]);

        return redirect()->to($back)->with('saved_guest', $person->slug);
    }

    public function removeGuest(Occasion $occasion, Person $person): RedirectResponse
    {
        $this->allow('view', $occasion);
        $occasion->guests()->where('person_id', $person->id)->delete();

        return back();
    }

    /** @return array{occasion: Occasion, tree: FamilyTree, words: PersonWords, count: int, rows: Collection<int, OccasionGuest>, groups: Collection<string, Collection<int, Person>>} */
    private function list(Request $request, Occasion $occasion, bool $livingOnly = false): array
    {
        $tree = FamilyTree::open($occasion->memorial, $this->user($request));
        $words = new PersonWords($tree, $tree->root === null ? [] : $tree->labels($tree->root));
        $sides = $tree->sides();
        $rows = $occasion->guests()->get()->toBase()->keyBy('person_id');
        $guests = $tree->people->only($rows->keys()->all())
            ->filter(fn (Person $person): bool => ! $livingOnly || $person->isAlive())
            ->sortBy(fn (Person $person): array => [$words->label($person), $words->name($person)]);
        /** @var Collection<string, Collection<int, Person>> $groups */
        $groups = $guests->groupBy(fn (Person $person): string => $sides[$person->id] ?? '')
            ->sortBy(fn (Collection $people, string $side): int => (int) array_search($side, self::SIDES, true));

        return ['occasion' => $occasion, 'tree' => $tree, 'words' => $words, 'count' => $guests->count(), 'rows' => $rows, 'groups' => $groups];
    }

    private function toTree(Occasion $occasion): RedirectResponse
    {
        return redirect()->route('memorials.family.both', [$occasion->memorial, 'list' => $occasion->slug]);
    }

    /** @return array{name: string, held_on: string|null, note: string|null} */
    private function written(Request $request): array
    {
        /** @var array{name: string, held_on: string|null, note: string|null} */
        return [
            'held_on' => null, 'note' => null,
            ...$request->validate([
                'name' => ['required', 'string', 'max:120'],
                'held_on' => ['nullable', 'date_format:Y-m-d', 'after:1900-01-01', 'before:2100-01-01'],
                'note' => ['nullable', 'string', 'max:500'],
            ], [
                'name.required' => __('occasions.errors.name'),
                'held_on.*' => __('admin.memorial.date_invalid'),
                '*.max' => __('admin.memorial.too_long'),
            ]),
        ];
    }

    /** @return Collection<int, Memorial> the pages whose tree this person may pick from */
    private function pages(User $user): Collection
    {
        return Memorial::query()->treeFamilyOf($user)->whereNotNull('owner_id')->whereNull('notable_field')->orderBy('name_bn')->get()->toBase();
    }

    private function allow(string $ability, Occasion $occasion): void
    {
        abort_if(Gate::denies($ability, $occasion), 404);
    }

    private function user(Request $request): User
    {
        return $request->user() ?? abort(404);
    }
}
