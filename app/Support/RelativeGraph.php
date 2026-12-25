<?php

namespace App\Support;

use App\Models\Memorial;
use App\Models\Person;
use App\Models\RelativeRequest;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * All the trees of one person and every tree joined to them, with the hidden people still in it,
 * so that a relation can be worked out through someone who may not be seen.
 *
 * Never hand its people to a view. Only App\Support\RelativeSearch uses it, and it shows only
 * what face() gives.
 */
class RelativeGraph extends PeopleGraph
{
    /** @var array<int, Person> for each person who may be shown, the entry to show */
    private array $faces = [];

    /** @var list<Person> the viewer's own entries, one for each tree that is not joined to another */
    public array $you = [];

    /** @var array<int, list<Person>> every entry of each person, by the id of the one that is drawn */
    private array $entries = [];

    /** @var array<int, int> accounts that let relatives find them, or that agreed with the viewer when asked by phone number */
    private array $findable = [];

    public static function of(User $viewer): self
    {
        $graph = new self($viewer);
        $pages = Memorial::query()->treeFamilyOf($viewer)->whereNull('notable_field')->pluck('id')->all();
        if ($pages !== []) {
            $graph->load(array_values($pages));
        }

        return $graph;
    }

    /** Someone the viewer may be told of; null for everyone else. */
    public function face(Person $person): ?Person
    {
        return $this->faces[$person->id] ?? null;
    }

    public function find(string $slug): ?Person
    {
        return $this->people->first(fn (Person $person): bool => $this->face($person)?->slug === $slug);
    }

    /** Where the letters begin in the name that is shown; null when they are not in it. */
    public function matches(Person $face, string $typed): ?int
    {
        return self::findIn($this->shown($face), $typed);
    }

    /** Someone who may be shown and whose number (E.164) this is, in a tree where the viewer may read it: the rule of FamilyTree::phoneOf(). */
    public function withPhone(string $phone): ?Person
    {
        return $this->people->first(fn (Person $person): bool => $this->face($person) !== null && array_filter($this->entries[$person->id],
            fn (Person $entry): bool => in_array($entry->home_memorial_id, $this->familyPages, true) && $entry->mayHavePhone() && $entry->phone === $phone) !== []);
    }

    /**
     * Where this account is in the trees, shown or not, when an agreement could show them. Only
     * for working out whether they may be asked.
     *
     * @return Collection<int, Person>
     */
    public function placesOf(User $user): Collection
    {
        return $this->people->filter(fn (Person $person): bool => array_filter($this->entries[$person->id],
            fn (Person $entry): bool => $entry->user_id === $user->id && ($this->isInFamilyOf($entry) || $this->mayAgree($entry, $this->entries[$person->id]))) !== []);
    }

    /** @param list<int> $pages */
    private function load(array $pages): void
    {
        [$people, $links, $joins] = $this->gather([], $pages, true);
        (new \Illuminate\Database\Eloquent\Collection($people))->load('memorial');
        $this->readPages($people);
        $entries = $this->entriesOf($people, $joins);
        $this->findable = User::query()->whereNotNull('findable_at')
            ->whereKey(array_values(array_unique(array_filter(array_map(fn (Person $person): ?int => $person->user_id, $people)))))->pluck('id', 'id')->all();
        foreach ($this->viewer === null ? [] : RelativeRequest::query()->agreedWith($this->viewer)->get(['asker_id', 'asked_id']) as $pair) {
            $other = $pair->asker_id === $this->viewer->id ? (int) $pair->asked_id : $pair->asker_id;
            $this->findable[$other] = $other;
        }

        // Families that have joined, and whoever may be seen anyway. A page only linked to one of them has agreed to nothing.
        $trusted = [...$this->familyPages, ...$this->joinedPages];
        $known = array_filter($people, fn (Person $person): bool => array_intersect($person->pageIds(), $trusted) !== []
            || $this->sees($person, $entries[$person->id] ?? [$person]));

        foreach ($known as $id => $person) {
            $same = array_values(array_filter($entries[$id] ?? [$person], fn (Person $entry): bool => isset($known[$entry->id])));
            $drawn = $this->entryToDraw($same) ?? $person;
            $this->drawnAs[$id] = $drawn->id;
            if ($drawn->id === $id) {
                $this->people->put($id, $person);
                $this->entries[$id] = $same;
                $face = $this->entryToDraw(array_values(array_filter($same, fn (Person $entry): bool => $this->sees($entry, $same) || $this->isFindable($entry, $same))));
                if ($face !== null) {
                    $this->faces[$id] = $face;
                }
            }
        }
        $this->connect($this->edges($known, $links), $links);

        $yours = array_filter($known, fn (Person $person): bool => $person->user_id === $this->viewer?->id && in_array($person->home_memorial_id, $this->familyPages, true));
        $this->you = array_values((new Collection($yours))->map(fn (Person $person): Person => $this->people->get($this->drawn($person->id)) ?? $person)->unique('id')->all());
    }

    /**
     * Someone living in a joined family who said yes themselves: to being found, or to the viewer.
     *
     * @param  list<Person>  $entries  every entry of this person
     */
    private function isFindable(Person $entry, array $entries): bool
    {
        return isset($this->findable[$entry->user_id ?? 0]) && $this->mayAgree($entry, $entries);
    }

    /**
     * Is a yes of theirs enough to show them? Only in a joined family, when surely 18, and when no
     * family calls them passed away.
     *
     * @param  list<Person>  $entries  every entry of this person
     */
    private function mayAgree(Person $entry, array $entries): bool
    {
        return in_array($entry->home_memorial_id, $this->joinedPages, true) && $entry->mayHavePhone()
            && array_filter($entries, fn (Person $other): bool => ! $other->isAlive()) === [];
    }

    protected function nearness(Person $entry): int
    {
        return $this->isInFamilyOf($entry) ? 0 : 1;
    }
}
