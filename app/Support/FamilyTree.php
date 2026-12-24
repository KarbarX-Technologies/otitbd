<?php

namespace App\Support;

use App\Enums\KinWords;
use App\Enums\LinkType;
use App\Enums\Visibility;
use App\Models\FamilyLink;
use App\Models\Memorial;
use App\Models\Person;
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
 * The caller has already checked that the viewer may open the page itself.
 */
class FamilyTree
{
    /** How far to follow links into other pages. Each round is two or three queries. */
    private const ROUNDS = 5;

    /** @var Collection<int, Person> everyone this viewer sees, by id */
    public Collection $people;

    public ?Person $root = null;

    /** The viewer's own entry, if they are in this tree. */
    public ?Person $you = null;

    /** @var array<int, list<int>> */
    private array $parents = [];

    /** @var array<int, list<int>> */
    private array $children = [];

    /** @var array<int, array<int, int>> for each parent, the place of each child whose place the family gave */
    private array $places = [];

    /** @var array<int, list<int>> */
    private array $spouses = [];

    /** @var list<int> pages whose tree the viewer is family of */
    private array $familyPages = [];

    /** @var list<int> own pages of the living whose tree the viewer has joined, and which stay closed */
    private array $closedPages = [];

    /** @var list<int> pages anyone may open */
    private array $listedPages = [];

    private function __construct(public readonly Memorial $page, public readonly ?User $viewer)
    {
        $this->people = new Collection;
    }

    public static function open(Memorial $page, ?User $viewer): self
    {
        $tree = new self($page, $viewer);
        $root = Person::query()->where('memorial_id', $page->id)->first();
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

    /**
     * People whose name has these letters in it, in either language, those that begin with them first.
     *
     * @return Collection<int, Person>
     */
    public function named(string $typed): Collection
    {
        // "য়" can be typed as one letter or two.
        $plain = fn (?string $text): string => mb_strtolower((string) \Normalizer::normalize(trim((string) $text)));
        $typed = $plain($typed);
        if ($typed === '') {
            return new Collection;
        }
        $at = fn (Person $person): int => min(array_map(
            fn (?string $name): int => ($found = mb_strpos($plain($name), $typed)) === false ? PHP_INT_MAX : $found,
            [$this->shown($person)->name_bn, $this->shown($person)->name_en],
        ));

        return $this->people->filter(fn (Person $person): bool => $at($person) < PHP_INT_MAX)
            ->sortBy(fn (Person $person): array => [$at($person) === 0 ? 0 : 1, $this->shown($person)->name, $person->id])->values();
    }

    /** May the viewer open the page this tree belongs to? Not someone who joined only the tree of a living person's own page. */
    public function opensPage(): bool
    {
        return $this->mayOpen($this->page->id);
    }

    /** Their own page, if this viewer may open it. */
    public function pageOf(Person $person): ?Memorial
    {
        return $person->memorial_id !== null && $this->mayOpen($person->memorial_id) ? $person->memorial : null;
    }

    /** Where the name, years and living state come from: their page when it may be opened. */
    public function shown(Person $person): Person|Memorial
    {
        return $this->pageOf($person) ?? $person;
    }

    /**
     * The number (E.164), only for the family of the page this person was added from: its owner
     * and those who have joined. Being family of a page joined to it is not enough.
     */
    public function phoneOf(Person $person): ?string
    {
        return in_array($person->home_memorial_id, $this->familyPages, true) && $person->mayHavePhone() ? $person->phone : null;
    }

    /** May this viewer change things around this person? */
    public function isInFamilyOf(Person $person): bool
    {
        return array_intersect($person->pageIds(), $this->familyPages) !== [];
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

    /** @return array<string, string> */
    public function key(): array
    {
        return $this->page->visibility === Visibility::Link && ! $this->isFamily() ? ['key' => $this->page->link_token] : [];
    }

    /**
     * What each person is called: from the viewer's own side once they are in the tree,
     * otherwise from the side of the person in the middle.
     *
     * @return array<int, string>
     */
    public function labels(Person $middle): array
    {
        $words = ($this->isFamily() ? $this->viewer?->kin_words : null) ?? $this->page->owner->kin_words ?? KinWords::Dada;
        $kin = new Kinship($this, $this->you ?? $middle, $words);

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

    /** @return Collection<int, Person> the father first */
    public function parentsOf(Person $person): Collection
    {
        return $this->pick($this->parents[$person->id] ?? [])
            ->sortBy(fn (Person $parent): array => [match ($parent->gender?->value) {
                'male' => 0, 'female' => 1, default => 2
            }, $parent->id])->values();
    }

    /** @return Collection<int, Person> the oldest first, as the family says or else by year; unknown last */
    public function childrenOf(Person $person): Collection
    {
        return $this->byAge($this->children[$person->id] ?? [], $this->places[$person->id] ?? []);
    }

    /** Has the family said who is older among this person's children? */
    public function hasOrder(Person $parent): bool
    {
        return ($this->places[$parent->id] ?? []) !== [];
    }

    /**
     * Is this brother or sister the older one? What the family says comes first, then two exact
     * and different years. Null when it is not known, or when two parents' orders disagree.
     */
    public function isElder(Person $person, Person $than): ?bool
    {
        $said = [];
        foreach ($this->places as $places) {
            if (isset($places[$person->id], $places[$than->id])) {
                $said[] = $places[$person->id] < $places[$than->id];
            }
        }
        if ($said !== []) {
            return count(array_unique($said)) === 1 ? $said[0] : null;
        }

        [$year, $about] = $person->bornIn();
        [$other, $otherAbout] = $than->bornIn();

        return $year === null || $other === null || $about || $otherAbout || $year === $other ? null : $year < $other;
    }

    /** @return Collection<int, Person> */
    public function spousesOf(Person $person): Collection
    {
        return $this->pick($this->spouses[$person->id] ?? []);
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

    /** @return Collection<int, Person> */
    public function siblingsOf(Person $person): Collection
    {
        $ids = $places = [];
        foreach ($this->parents[$person->id] ?? [] as $parent) {
            $ids = [...$ids, ...array_diff($this->children[$parent], [$person->id])];
            // Two parents' places cannot be mixed: take the one who has more of them.
            $theirs = $this->places[$parent] ?? [];
            $places = count($theirs) > count($places) ? $theirs : $places;
        }

        return $this->byAge(array_values(array_unique($ids)), $places);
    }

    public function areSpouses(Person $a, Person $b): bool
    {
        return in_array($b->id, $this->spouses[$a->id] ?? [], true);
    }

    private function load(Person $root): void
    {
        $people = [$root->id => $root];
        $links = [];
        $seen = [];
        $pages = $root->pageIds();

        for ($round = 0; $pages !== [] && $round < self::ROUNDS; $round++) {
            $new = Person::query()->whereNotIn('id', array_keys($people))
                ->where(fn ($query) => $query->whereIn('home_memorial_id', $pages)->orWhereIn('memorial_id', $pages))->get()->keyBy('id')->all();
            if ($round === 0) {
                $new[$root->id] = $root;
            }
            $people += $new;

            $far = [];
            foreach (FamilyLink::query()->touching(array_keys($new))->get() as $link) {
                $links[$link->id] = $link;
                $far = [...$far, $link->from_person_id, $link->to_person_id];
            }
            $far = array_values(array_diff(array_unique($far), array_keys($people)));
            if ($far !== []) {
                $people += Person::query()->whereKey($far)->get()->keyBy('id')->all();
            }

            $seen = [...$seen, ...$pages];
            $pages = array_values(array_diff($this->pagesOf($people), $seen));
        }

        $this->keepVisible($root, $people, $links);
    }

    /**
     * @param  array<int, Person>  $people
     * @param  array<int, FamilyLink>  $links
     */
    private function keepVisible(Person $root, array $people, array $links): void
    {
        $pages = $this->pagesOf($people);
        $this->listedPages = array_values(Memorial::query()->publiclyListed()->whereKey($pages)->pluck('id')->all());
        $family = $this->viewer === null ? new Collection : Memorial::query()->treeFamilyOf($this->viewer)->whereKey($pages)->get();
        $this->familyPages = array_values($family->pluck('id')->all());
        $this->closedPages = array_values($family->filter(fn (Memorial $page): bool => $page->isOwnPageWhileAlive() && $page->owner_id !== $this->viewer?->id)->pluck('id')->all());

        $visible = array_filter($people, $this->sees(...));
        $next = [];
        foreach ($links as $link) {
            [$from, $to] = [$link->from_person_id, $link->to_person_id];
            if (isset($visible[$from], $visible[$to])) {
                $next[$from][] = $to;
                $next[$to][] = $from;
            }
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

        foreach ($links as $link) {
            [$from, $to] = [$link->from_person_id, $link->to_person_id];
            if (! isset($reached[$from], $reached[$to])) {
                continue;
            }
            if ($link->type === LinkType::ParentOf) {
                $this->children[$from][] = $to;
                $this->parents[$to][] = $from;
                if ($link->position !== null) {
                    $this->places[$from][$to] = $link->position;
                }
            } else {
                $this->spouses[$from][] = $to;
                $this->spouses[$to][] = $from;
            }
        }

        $this->root = $root;
        $this->people = (new \Illuminate\Database\Eloquent\Collection($reached))->load('memorial.portrait')->keyBy('id')->toBase();
        // Someone in two joined trees may have an entry in each: the one of this page comes first.
        $this->you = $this->viewer === null ? null : $this->people->where('user_id', $this->viewer->id)
            ->sortBy(fn (Person $person): int => $person->home_memorial_id === $this->page->id ? 0 : 1)->first();
    }

    private function sees(Person $person): bool
    {
        if (array_intersect($person->pageIds(), $this->familyPages) !== []) {
            return true;
        }

        return $person->memorial_id !== null ? $this->mayOpen($person->memorial_id)
            : ! $person->is_living && $this->mayOpen($person->home_memorial_id);
    }

    private function mayOpen(int $pageId): bool
    {
        return ! in_array($pageId, $this->closedPages, true) && $this->isOpen($pageId);
    }

    private function isOpen(int $pageId): bool
    {
        return $pageId === $this->page->id || in_array($pageId, $this->familyPages, true) || in_array($pageId, $this->listedPages, true);
    }

    /**
     * @param  array<int, Person>  $people
     * @return list<int>
     */
    private function pagesOf(array $people): array
    {
        $pages = [];
        foreach ($people as $person) {
            foreach ($person->pageIds() as $id) {
                $pages[$id] = $id;
            }
        }

        return array_values($pages);
    }

    /**
     * @param  list<int>  $ids
     * @return Collection<int, Person>
     */
    private function pick(array $ids): Collection
    {
        return $this->people->only($ids)->sortKeys()->values();
    }

    /**
     * Those with a place first, in that order. Each of the others goes before the first one born later.
     *
     * @param  list<int>  $ids
     * @param  array<int, int>  $places
     * @return Collection<int, Person>
     */
    private function byAge(array $ids, array $places): Collection
    {
        $year = fn (Person $person): int => $this->shown($person)->birth_year ?? 9999;
        [$placed, $others] = $this->pick($ids)->partition(fn (Person $person): bool => isset($places[$person->id]));

        $sorted = $placed->sortBy(fn (Person $person): int => $places[$person->id])->values()->all();
        foreach ($others->sortBy(fn (Person $person): array => [$year($person), $person->id]) as $person) {
            $at = count($sorted);
            foreach ($sorted as $i => $next) {
                if ($this->shown($next)->birth_year !== null && $year($next) > $year($person)) {
                    $at = $i;
                    break;
                }
            }
            array_splice($sorted, $at, 0, [$person]);
        }

        return new Collection($sorted);
    }
}
