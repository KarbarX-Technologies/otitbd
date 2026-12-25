<?php

namespace App\Support;

use App\Enums\LinkType;
use App\Models\FamilyLink;
use App\Models\Memorial;
use App\Models\Person;
use App\Models\PersonMergeRequest;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * People and the links between them, for one viewer: loading pages and the trees joined to them,
 * drawing the entries of one person as one, and who the viewer may see. FamilyTree keeps only
 * those; RelativeGraph also keeps the hidden ones, and must not give out who they are.
 */
abstract class PeopleGraph
{
    /** How far to follow links into other pages. Each round is a few queries. */
    protected const ROUNDS = 5;

    /** @var Collection<int, Person> by id */
    public Collection $people;

    /** @var array<int, list<int>> */
    protected array $parents = [];

    /** @var array<int, list<int>> */
    protected array $children = [];

    /** @var array<int, array<int, int>> for each parent, the place of each child whose place the family gave */
    protected array $places = [];

    /** @var array<int, list<int>> */
    protected array $spouses = [];

    /** @var list<int> pages whose tree the viewer is family of */
    protected array $familyPages = [];

    /** @var list<int> own pages of the living whose tree the viewer has joined, and which stay closed */
    protected array $closedPages = [];

    /** @var list<int> pages of families who joined their tree with one of the viewer's, directly or through another */
    protected array $joinedPages = [];

    /** @var array<int, int> for each entry of someone who has several, the one that is drawn */
    protected array $drawnAs = [];

    /** @var list<int> pages anyone may open */
    protected array $listedPages = [];

    protected function __construct(public readonly ?User $viewer)
    {
        $this->people = new Collection;
    }

    /** Which entry of someone in several trees is drawn: the one with the lowest number. */
    abstract protected function nearness(Person $entry): int;

    /**
     * Everyone in these pages, and in pages linked or joined to them.
     *
     * @param  array<int, Person>  $people  already read
     * @param  list<int>  $pages
     * @return array{array<int, Person>, array<int, FamilyLink>, list<array{int, int}>} people, links, and two entries of one person each
     */
    protected function gather(array $people, array $pages, bool $withJoins): array
    {
        $links = $joins = $seen = $asked = [];

        for ($round = 0; $pages !== [] && $round < self::ROUNDS; $round++) {
            $people += Person::query()->whereNotIn('id', array_keys($people))
                ->where(fn ($query) => $query->whereIn('home_memorial_id', $pages)->orWhereIn('memorial_id', $pages))->get()->keyBy('id')->all();
            $new = array_values(array_diff(array_keys($people), $asked));
            $asked = [...$asked, ...$new];

            $far = [];
            foreach (FamilyLink::query()->touching($new)->get() as $link) {
                $links[$link->id] = $link;
                $far = [...$far, $link->from_person_id, $link->to_person_id];
            }
            if ($withJoins) {
                foreach (PersonMergeRequest::query()->joined()->touching($new)->get(['id', 'person_id', 'duplicate_id']) as $join) {
                    $joins[$join->id] = [$join->person_id, (int) $join->duplicate_id];
                    $far = [...$far, ...$joins[$join->id]];
                }
            }
            $far = array_values(array_diff(array_unique($far), array_keys($people)));
            if ($far !== []) {
                $people += Person::query()->whereKey($far)->get()->keyBy('id')->all();
            }

            $seen = [...$seen, ...$pages];
            $pages = array_values(array_diff($this->pagesOf($people), $seen));
        }

        return [$people, $links, array_values($joins)];
    }

    /** @param array<int, Person> $people */
    protected function readPages(array $people): void
    {
        $pages = $this->pagesOf($people);
        $this->listedPages = array_values(Memorial::query()->publiclyListed()->whereKey($pages)->pluck('id')->all());
        $family = $this->viewer === null ? new Collection : Memorial::query()->treeFamilyOf($this->viewer)->whereKey($pages)->get();
        $this->familyPages = array_values($family->pluck('id')->all());
        $this->closedPages = array_values($family->filter(fn (Memorial $page): bool => $page->isOwnPageWhileAlive() && $page->owner_id !== $this->viewer?->id)->pluck('id')->all());
    }

    /**
     * @param  list<array{LinkType, int, int}>  $edges
     * @param  array<int, FamilyLink>  $links
     */
    protected function connect(array $edges, array $links): void
    {
        foreach ($edges as [$type, $from, $to]) {
            if ($type === LinkType::ParentOf) {
                $this->children[$from][] = $to;
                $this->parents[$to][] = $from;
            } else {
                $this->spouses[$from][] = $to;
                $this->spouses[$to][] = $from;
            }
        }
        $this->places = $this->placesIn($links);
    }

    /** Where the letters begin in this name, in either language; null when they are not in it. */
    protected static function findIn(Person|Memorial $named, string $typed): ?int
    {
        // "য়" can be typed as one letter or two.
        $plain = fn (?string $text): string => mb_strtolower((string) \Normalizer::normalize(trim((string) $text)));
        $typed = $plain($typed);
        $found = $typed === '' ? [] : array_filter(
            array_map(fn (?string $name): int|false => mb_strpos($plain($name), $typed), [$named->name_bn, $named->name_en]),
            fn (int|false $at): bool => $at !== false,
        );

        return $found === [] ? null : (int) min($found);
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

    /** May this viewer change things around this person? */
    public function isInFamilyOf(Person $person): bool
    {
        return array_intersect($person->pageIds(), $this->familyPages) !== [];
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

    /**
     * The entries of everyone who has more than one, by the id of each entry. Only joins between
     * families that reach the viewer's own count; those families' pages are remembered.
     *
     * @param  array<int, Person>  $people
     * @param  list<array{int, int}>  $joins
     * @return array<int, list<Person>>
     */
    protected function entriesOf(array $people, array $joins): array
    {
        $joins = array_filter($joins, fn (array $pair): bool => isset($people[$pair[0]], $people[$pair[1]]));
        $reached = $this->familyPages;
        do {
            $before = count($reached);
            foreach ($joins as [$one, $two]) {
                $homes = [$people[$one]->home_memorial_id, $people[$two]->home_memorial_id];
                if (array_intersect($homes, $reached) !== []) {
                    $reached = array_values(array_unique([...$reached, ...$homes]));
                }
            }
        } while (count($reached) > $before);
        $this->joinedPages = array_values(array_diff($reached, $this->familyPages));

        $entries = [];
        foreach ($joins as [$one, $two]) {
            if (! in_array($people[$one]->home_memorial_id, $reached, true)) {
                continue;
            }
            $all = [];
            foreach ([...($entries[$one] ?? [$people[$one]]), ...($entries[$two] ?? [$people[$two]])] as $entry) {
                $all[$entry->id] = $entry;
            }
            foreach ($all as $id => $entry) {
                $entries[$id] = array_values($all);
            }
        }

        return $entries;
    }

    /**
     * The nearest one, as nearness() says.
     *
     * @param  list<Person>  $entries  those the viewer may see
     */
    protected function entryToDraw(array $entries): ?Person
    {
        usort($entries, fn (Person $a, Person $b): int => [$this->nearness($a), $a->id] <=> [$this->nearness($b), $b->id]);

        return $entries[0] ?? null;
    }

    protected function drawn(int $id): int
    {
        return $this->drawnAs[$id] ?? $id;
    }

    /**
     * The links between those who are drawn, each once. Two families may each have written down a
     * father later: what the drawn entry's own family says stands, and nobody gets a second one.
     *
     * @param  array<int, Person>  $visible
     * @param  array<int, FamilyLink>  $links
     * @return list<array{LinkType, int, int}>
     */
    protected function edges(array $visible, array $links): array
    {
        $isOwn = fn (FamilyLink $link): bool => $this->drawn($link->to_person_id) === $link->to_person_id;
        [$own, $others] = (new Collection($links))->sortKeys()->partition($isOwn);

        $edges = $parents = [];
        foreach ($own->concat($others) as $link) {
            [$from, $to] = [$this->drawn($link->from_person_id), $this->drawn($link->to_person_id)];
            if (! isset($visible[$from], $visible[$to]) || $from === $to) {
                continue;
            }
            if ($link->type === LinkType::ParentOf) {
                $known = $parents[$to] ?? [];
                $gender = $visible[$from]->gender;
                if (! $isOwn($link) && ! isset($known[$from]) && (count($known) >= 2 || ($gender !== null && in_array($gender, $known, true)))) {
                    continue;
                }
                $parents[$to][$from] = $gender;
            } elseif ($from > $to) {
                [$from, $to] = [$to, $from];
            }
            $edges[$link->type->value.'-'.$from.'-'.$to] = [$link->type, $from, $to];
        }

        return array_values($edges);
    }

    /**
     * The places of each parent's children. Two families' orders are not mixed: the drawn entry's
     * own comes first, else the one that places more of them.
     *
     * @param  array<int, FamilyLink>  $links
     * @return array<int, array<int, int>>
     */
    protected function placesIn(array $links): array
    {
        $said = [];
        foreach ($links as $link) {
            [$from, $to] = [$this->drawn($link->from_person_id), $this->drawn($link->to_person_id)];
            if ($link->type === LinkType::ParentOf && $link->position !== null && in_array($to, $this->children[$from] ?? [], true)) {
                $said[$from][$link->from_person_id][$to] = $link->position;
            }
        }

        $places = [];
        foreach ($said as $parent => $orders) {
            uasort($orders, fn (array $a, array $b): int => count($b) <=> count($a));
            $places[$parent] = $orders[$parent] ?? reset($orders);
        }

        return $places;
    }

    /** @param list<Person> $entries every entry of this person in joined trees, this one included */
    protected function sees(Person $person, array $entries): bool
    {
        if ($this->isInFamilyOf($person)) {
            return true;
        }
        if ($person->memorial_id !== null) {
            return $this->mayOpen($person->memorial_id);
        }
        if ($person->is_living) {
            return false;
        }

        // Another family is shown nobody whom any of the families still calls living.
        return $this->mayOpen($person->home_memorial_id) || (in_array($person->home_memorial_id, $this->joinedPages, true)
            && array_filter($entries, fn (Person $entry): bool => $entry->is_living) === []);
    }

    protected function mayOpen(int $pageId): bool
    {
        return ! in_array($pageId, $this->closedPages, true) && $this->isOpen($pageId);
    }

    protected function isOpen(int $pageId): bool
    {
        return in_array($pageId, $this->familyPages, true) || in_array($pageId, $this->listedPages, true);
    }

    /**
     * @param  array<int, Person>  $people
     * @return list<int>
     */
    protected function pagesOf(array $people): array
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
    protected function pick(array $ids): Collection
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
    protected function byAge(array $ids, array $places): Collection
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
