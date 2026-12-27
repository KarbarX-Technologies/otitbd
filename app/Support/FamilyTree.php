<?php

namespace App\Support;

use App\Enums\KinWords;
use App\Enums\Visibility;
use App\Models\FamilyLink;
use App\Models\Memorial;
use App\Models\Person;
use App\Models\PersonMergeRequest;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * A page's family tree as one viewer may see it. Everything a screen shows comes from here, so
 * a hidden person is never in a view at all.
 *
 * Someone is visible when the viewer is family of the page they were added from or of their own
 * page; when their own page is publicly listed; or when they have passed away, have only a name,
 * and were added from a page this viewer may open. The walk goes only from one visible person to
 * the next, so nothing shows that somebody is missing.
 *
 * When two families have joined their trees (PersonMergeRequest), the family of one also sees the
 * other's people who have passed away and have only a name. That passes on from family to family.
 * It never shows anyone living, and visitors see no more than before. Entries of one person are
 * drawn as one: the viewer's own family's entry.
 *
 * The caller has already checked that the viewer may open the page itself.
 */
class FamilyTree extends PeopleGraph
{
    public ?Person $root = null;

    /** The viewer's own entry, if they are in this tree. */
    public ?Person $you = null;

    private bool $hasPhotos = false;

    private function __construct(public readonly Memorial $page, ?User $viewer)
    {
        parent::__construct($viewer);
    }

    /** @param Person|null $root the entry of the page's person, when the caller has just read it */
    public static function open(Memorial $page, ?User $viewer, ?Person $root = null): self
    {
        $tree = new self($page, $viewer);
        $root ??= Person::query()->where('memorial_id', $page->id)->first();
        if ($root !== null) {
            $tree->load($root);
        }

        return $tree;
    }

    /** Is the viewer family of the tree that is open? */
    public function isFamily(): bool
    {
        return in_array($this->page->id, $this->familyPages, true) || $this->page->isTreeFamily($this->viewer);
    }

    /** Is there anyone besides the person of the page? */
    public function hasRelatives(): bool
    {
        return $this->people->count() > 1;
    }

    public function find(string $slug): ?Person
    {
        return $this->people->firstWhere('slug', $slug);
    }

    /** Someone the viewer sees only because two trees are joined: nothing of theirs can be changed or linked to. */
    public function isFromJoinedFamily(Person $person): bool
    {
        return in_array($person->home_memorial_id, $this->joinedPages, true) && ! $this->isInFamilyOf($person);
    }

    /**
     * People whose name has these letters in it, in either language, those that begin with them first.
     *
     * @return Collection<int, Person>
     */
    public function named(string $typed): Collection
    {
        $at = fn (Person $person): ?int => self::findIn($this->shown($person), $typed);

        return $this->people->filter(fn (Person $person): bool => $at($person) !== null)
            ->sortBy(fn (Person $person): array => [$at($person) === 0 ? 0 : 1, $this->shown($person)->name, $person->id])->values();
    }

    /** May the viewer open the page this tree belongs to? Not someone who joined only the tree of a living person's own page. */
    public function opensPage(): bool
    {
        return $this->mayOpen($this->page->id);
    }

    /**
     * The number (E.164), only for the family of the page this person was added from: its owner
     * and those who have joined. Being family of a page joined to it is not enough.
     */
    public function phoneOf(Person $person): ?string
    {
        return in_array($person->home_memorial_id, $this->familyPages, true) && $person->mayHavePhone() ? $person->phone : null;
    }

    /** May this viewer put them on a guest list? Someone living, whose entry they may open. */
    public function mayInvite(Person $person): bool
    {
        return $person->isAlive() && $this->isInFamilyOf($person);
    }

    /** The page a relative of this person would belong to: the open one when it can, else the person's own. Null when this viewer may not add. */
    public function homeFor(Person $to): ?Memorial
    {
        if ($this->viewer === null) {
            return null;
        }
        if (in_array($this->page->id, $to->pageIds(), true) && $this->viewer->can('growTree', $this->page)) {
            return $this->page;
        }

        foreach ([$to->home, $to->memorial] as $page) {
            if ($page !== null && $this->viewer->can('growTree', $page)) {
                return $page;
            }
        }

        return null;
    }

    /**
     * An address in this tree, with the secret key when the page was opened by its link.
     *
     * @param  array<string, string>  $query
     */
    public function url(string $route, array $query = []): string
    {
        return route($route, [$this->page, ...$query, ...$this->key()]);
    }

    /** May this tree be sent to people outside the family at all? Not while the person of the page is living. */
    public function isOpenToGuests(): bool
    {
        return ! $this->page->is_living && match ($this->page->visibility) {
            Visibility::Public => $this->page->isPubliclyListed(),
            Visibility::Link => true,
            Visibility::Family => false,
        };
    }

    /**
     * The address of the whole tree to send to anyone, with the secret key of a link-only page.
     * Null when a guest may not open it, or would find nobody there. It never names one person:
     * a guest may not see them.
     */
    public function shareUrl(): ?string
    {
        if (! $this->isOpenToGuests()) {
            return null;
        }
        $guest = $this->viewer === null ? $this : self::open($this->page, null);

        return $guest->hasRelatives() ? route('memorials.family.tree', [$this->page, ...$guest->key()]) : null;
    }

    /** The address of someone's own page, if this viewer may open it. */
    public function pageUrl(Person $person): ?string
    {
        $page = $this->pageOf($person);

        return $page === null ? null : route('memorials.show', [$page, ...($page->id === $this->page->id ? $this->key() : [])]);
    }

    /**
     * The portrait of their page, if this viewer may open that page; else the photo kept in the
     * tree, only for the family of the page this person was added from (as with phoneOf()).
     */
    public function photoOf(Person $person): ?string
    {
        $this->loadPhotos();

        return $this->pageOf($person)?->portrait?->thumbUrl()
            ?? (in_array($person->home_memorial_id, $this->familyPages, true) ? $person->photo?->url() : null);
    }

    /** For everyone at once, the first time a screen draws a face; many trees are opened only to ask who is in them. */
    private function loadPhotos(): void
    {
        if (! $this->hasPhotos) {
            $this->hasPhotos = true;
            (new \Illuminate\Database\Eloquent\Collection($this->people->all()))
                ->loadMissing(['memorial.portrait', ...($this->familyPages === [] ? [] : ['photo'])]);
        }
    }

    /** @return array<string, string> */
    public function key(): array
    {
        return $this->page->visibility === Visibility::Link && ! $this->isFamily() ? ['key' => $this->page->link_token] : [];
    }

    /** Reuse the same walk for the relationship names and the path to a selected relative. */
    private ?Kinship $viewerKinship = null;

    public function kinship(Person $middle): Kinship
    {
        $words = ($this->isFamily() ? $this->viewer?->kin_words : null) ?? $this->page->owner->kin_words ?? KinWords::Dada;

        if ($this->you !== null) {
            return $this->viewerKinship ??= new Kinship($this, $this->you, $words);
        }

        return new Kinship($this, $middle, $words);
    }

    /**
     * What each person is called: from the viewer's own side once they are in the tree,
     * otherwise from the side of the person in the middle.
     *
     * @return array<int, string>
     */
    public function labels(Person $middle): array
    {
        $kin = $this->kinship($middle);

        return $this->people->map(fn (Person $person): string => $kin->name($person)
            ?? ($this->you !== null ? __('kinship.you') : ($person->id === $this->root?->id ? __('kinship.middle') : '')))->all();
    }

    /** @return array<int, string> the viewer's side each person is on, as Kinship::side() says; nobody's until the viewer is in the tree */
    public function sides(): array
    {
        if ($this->you === null) {
            return [];
        }
        $kin = new Kinship($this, $this->you);

        return $this->people->map($kin->side(...))->all();
    }

    /** Has the family said who is older among this person's children? */
    public function hasOrder(Person $parent): bool
    {
        return ($this->places[$parent->id] ?? []) !== [];
    }

    /**
     * Spouses, then anyone they have a child with.
     *
     * @return Collection<int, Person>
     */
    public function partnersOf(Person $person): Collection
    {
        $ids = $this->spouses[$person->id] ?? [];
        foreach ($this->children[$person->id] ?? [] as $child) {
            $ids = [...$ids, ...array_diff($this->parents[$child], [$person->id])];
        }

        return $this->pick(array_values(array_unique($ids)));
    }

    public function areSpouses(Person $a, Person $b): bool
    {
        return in_array($b->id, $this->spouses[$a->id] ?? [], true);
    }

    private function load(Person $root): void
    {
        // Joined trees are for the family alone.
        [$people, $links, $joins] = $this->gather([$root->id => $root], $root->pageIds(), $this->page->isTreeFamily($this->viewer));
        $this->keepVisible($root, $people, $links, $joins);
    }

    /**
     * @param  array<int, Person>  $people
     * @param  array<int, FamilyLink>  $links
     * @param  list<array{int, int}>  $joins  two entries of one person each
     */
    private function keepVisible(Person $root, array $people, array $links, array $joins): void
    {
        $this->readPages($people);

        $this->root = $root;
        $entries = $this->entriesOf($people, $joins);
        $visible = array_filter($people, fn (Person $person): bool => $this->sees($person, $entries[$person->id] ?? [$person]));
        foreach ($entries as $id => $same) {
            $drawn = $this->entryToDraw(array_values(array_filter($same, fn (Person $entry): bool => isset($visible[$entry->id]))));
            if ($drawn !== null) {
                $this->drawnAs[$id] = $drawn->id;
            }
        }

        $edges = $this->edges($visible, $links);
        $next = [];
        foreach ($edges as [, $from, $to]) {
            $next[$from][] = $to;
            $next[$to][] = $from;
        }

        $reached = [$root->id => $visible[$root->id]];
        $queue = [$root->id];
        while ($queue !== []) {
            foreach ($next[array_shift($queue)] ?? [] as $id) {
                if (! isset($reached[$id])) {
                    $reached[$id] = $visible[$id];
                    $queue[] = $id;
                }
            }
        }

        $this->connect(array_values(array_filter($edges, fn (array $edge): bool => isset($reached[$edge[1]]))), $links);

        $this->people = (new \Illuminate\Database\Eloquent\Collection($reached))->load('memorial')->keyBy('id')->toBase();
        // Someone in two linked trees may have an entry in each: the one of this page comes first.
        $yours = $this->viewer === null ? [] : array_filter($people, fn (Person $person): bool => $person->user_id === $this->viewer->id);
        $this->you = $this->people->only(array_map(fn (Person $person): int => $this->drawn($person->id), $yours))
            ->sortBy(fn (Person $person): int => $person->home_memorial_id === $this->page->id ? 0 : 1)->first();
    }

    protected function nearness(Person $entry): int
    {
        return match (true) {
            $entry->id === $this->root?->id => 0,
            in_array($this->page->id, $entry->pageIds(), true) => 1,
            $this->isInFamilyOf($entry) => 2,
            default => 3,
        };
    }

    protected function isOpen(int $pageId): bool
    {
        return $pageId === $this->page->id || parent::isOpen($pageId);
    }
}
