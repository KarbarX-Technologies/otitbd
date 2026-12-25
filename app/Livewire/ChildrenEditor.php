<?php

namespace App\Livewire;

use App\Actions\AddRelative;
use App\Actions\OrderChildren;
use App\Enums\Gender;
use App\Enums\Relation;
use App\Models\Memorial;
use App\Models\Person;
use App\Models\User;
use App\Support\FamilyTree;
use App\Support\PersonFacts;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * All the children of one person on one screen: add several at once and say who is older.
 * One save writes everything or nothing. Every call checks again that this viewer may add here.
 */
class ChildrenEditor extends Component
{
    /** New children one save may add. */
    public const MAX_NEW = 20;

    private const EMPTY_ROW = ['name_bn' => '', 'gender' => '', 'living' => '', 'birth_year' => '', 'birth_about' => false];

    #[Locked]
    public int $memorialId;

    #[Locked]
    public string $parentSlug;

    /** The secret of a page opened by its link. */
    #[Locked]
    public ?string $linkKey = null;

    /** @var array<string, array<string, mixed>> what is typed for each new child, by row */
    public array $rows = [];

    /** @var list<string> the eldest first: the slug of a child in the tree, or the row of a new one */
    #[Locked]
    public array $order = [];

    #[Locked]
    public int $made = 0;

    /** The slug of the new children's other parent; empty when not known. */
    public string $otherParent = '';

    public bool $unknownOrder = false;

    public function mount(Memorial $memorial, Person $parent, ?string $linkKey = null): void
    {
        $this->memorialId = $memorial->id;
        $this->parentSlug = $parent->slug;
        $this->linkKey = $linkKey;

        [$tree, $parent] = $this->open();
        $children = $this->children($tree, $parent);
        $this->order = array_values($children->pluck('slug')->all());
        $this->otherParent = (string) $this->partners($tree, $parent)->first()?->slug;
        // Children already listed in no particular order must not become "older" and "younger" by a save.
        $this->unknownOrder = ! $tree->hasOrder($parent)
            && $children->sliding(2)->contains(fn (Collection $pair): bool => $tree->isElder($pair->firstOrFail(), $pair->last() ?? $pair->firstOrFail()) !== true);
        for ($i = $children->isEmpty() ? 3 : 1; $i > 0; $i--) {
            $this->addRow();
        }
    }

    public function addRow(): void
    {
        if (count($this->rows) < self::MAX_NEW) {
            $row = 'new-'.++$this->made;
            $this->rows[$row] = self::EMPTY_ROW;
            $this->order[] = $row;
        }
    }

    public function removeRow(string $row): void
    {
        unset($this->rows[$row]);
        $this->order = array_values(array_filter($this->order, fn (string $key): bool => $key !== $row || ! str_starts_with($row, 'new-')));
    }

    /** One place towards the eldest (-1) or the youngest (1). */
    public function move(string $key, int $by): void
    {
        $from = array_search($key, $this->order, true);
        $to = $from === false ? -1 : $from + ($by <=> 0);
        if ($from !== false && isset($this->order[$to])) {
            [$this->order[$from], $this->order[$to]] = [$this->order[$to], $this->order[$from]];
            $this->order = array_values($this->order);
        }
    }

    public function save(AddRelative $add, OrderChildren $sort): void
    {
        [$tree, $parent, $home, $user] = $this->open();
        $new = $this->newChildren();
        $otherParent = $this->partners($tree, $parent)->firstWhere('slug', $this->otherParent);
        $ids = $this->children($tree, $parent)->pluck('id', 'slug')->all();

        DB::transaction(function () use ($add, $sort, $tree, $parent, $home, $user, $new, $otherParent, $ids): void {
            foreach ($new as $row => [$relation, $facts]) {
                try {
                    $ids[$row] = $add->handle($tree, $home, $parent, $relation, $facts, $user, $otherParent)->id;
                } catch (ValidationException $refused) {
                    throw ValidationException::withMessages(['relation' => $facts['name_bn'].': '.$refused->getMessage()]);
                }
            }
            $eldestFirst = array_values(array_filter(array_map(fn (string $key): ?int => $ids[$key] ?? null, $this->order)));
            $sort->handle($parent, $this->unknownOrder ? [] : $eldestFirst);
        });

        session()->flash('status', __('tree.children_saved'));
        $this->redirect($tree->url('memorials.family', ['person' => $parent->slug]));
    }

    public function render(): View
    {
        [$tree, $parent] = $this->open();

        return view('livewire.children-editor', [
            'tree' => $tree,
            'parent' => $parent,
            'children' => $this->children($tree, $parent)->keyBy('slug'),
            'partners' => $this->partners($tree, $parent),
        ]);
    }

    /**
     * The rows someone has written in, checked; every mistake is reported at its own field.
     *
     * @return array<string, array{Relation, array<string, mixed>}>
     */
    private function newChildren(): array
    {
        $new = $errors = [];
        foreach ($this->order as $row) {
            $typed = $this->rows[$row] ?? null;
            if (! is_array($typed) || array_filter($typed) === []) {
                continue;
            }
            $gender = is_string($typed['gender'] ?? null) ? Gender::tryFrom($typed['gender']) : null;
            if ($gender === null) {
                $errors["rows.$row.gender"] = __('tree.errors.son_or_daughter');
            }
            try {
                $facts = PersonFacts::from(new Request($typed));
                if ($gender !== null) {
                    $new[$row] = [$gender === Gender::Male ? Relation::Son : Relation::Daughter, $facts];
                }
            } catch (ValidationException $wrong) {
                foreach ($wrong->errors() as $field => $messages) {
                    $errors["rows.$row.$field"] = $messages;
                }
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $new;
    }

    /** @return Collection<int, Person> without those a joined family wrote down: theirs to change */
    private function children(FamilyTree $tree, Person $parent): Collection
    {
        return $tree->childrenOf($parent)->reject($tree->isFromJoinedFamily(...))->values();
    }

    /** @return Collection<int, Person> */
    private function partners(FamilyTree $tree, Person $parent): Collection
    {
        return $tree->partnersOf($parent)->reject($tree->isFromJoinedFamily(...))->values();
    }

    /**
     * The tree and the person, checked again on every call; "not found" for anyone who may not add here.
     *
     * @return array{FamilyTree, Person, Memorial, User}
     */
    private function open(): array
    {
        $memorial = Memorial::query()->find($this->memorialId);
        $user = Auth::user();
        abort_if(! config('features.family_tree') || $memorial === null || ! $user instanceof User || Gate::denies('viewTree', [$memorial, $this->linkKey]), 404);

        $tree = FamilyTree::open($memorial, $user);
        $parent = $tree->find($this->parentSlug);
        $home = $parent === null ? null : $tree->homeFor($parent);
        abort_if($parent === null || $home === null, 404);

        return [$tree, $parent, $home, $user];
    }
}
