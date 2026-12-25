<?php

namespace App\Support;

use App\Enums\KinWords;
use App\Models\Memorial;
use App\Models\Person;
use App\Models\User;

/**
 * "How is this person related to me?" Looks for a name in all the trees of one person and those
 * joined to them. A hidden person can be a step on the way, but never by name: only what
 * RelativeGraph::face() allows leaves this class.
 */
class RelativeSearch
{
    public const MOST = 20;

    /** The fewest letters to look for. */
    public const LETTERS = 2;

    private RelativeGraph $graph;

    /** @var list<Kinship> one for each of the viewer's own entries */
    private array $kin;

    public function __construct(User $viewer)
    {
        $this->graph = RelativeGraph::of($viewer);
        $this->kin = array_map(fn (Person $you): Kinship => new Kinship($this->graph, $you, $viewer->kin_words ?? KinWords::Dada), $this->graph->you);
    }

    /** Has the viewer said which entry is theirs? Without it there is nobody to be related to. */
    public function knowsYou(): bool
    {
        return $this->kin !== [];
    }

    /**
     * Those whose name begins with these letters first. Nothing tells a name nobody has from one
     * that is hidden or not related.
     *
     * @return list<array{person: Person, shown: Person|Memorial, relation: string, hasWay: bool}>
     */
    public function named(string $typed): array
    {
        $found = [];
        foreach ($this->knowsYou() ? $this->graph->people : [] as $person) {
            $face = $this->graph->face($person);
            $at = $face === null ? null : $this->graph->matches($face, $typed);
            if ($face === null || $at === null || in_array($person->id, array_map(fn (Person $you): int => $you->id, $this->graph->you), true)) {
                continue;
            }
            $row = $this->row($person);
            if ($row !== null) {
                $found[] = $row + ['order' => [$at === 0 ? 0 : 1, $row['shown']->name, $face->id]];
            }
        }
        usort($found, fn (array $a, array $b): int => $a['order'] <=> $b['order']);

        return array_map(fn (array $row): array => array_diff_key($row, ['order' => true]), $found);
    }

    /**
     * Whose number (E.164) this is, when a tree already shows it to the viewer.
     *
     * @return array{person: Person, shown: Person|Memorial, relation: string, hasWay: bool}|null
     */
    public function withPhone(string $phone): ?array
    {
        $person = $this->knowsYou() ? $this->graph->withPhone($phone) : null;

        return $person === null ? null : $this->row($person);
    }

    /** Does a path join the two, so that this account may be asked? Never tell the viewer. */
    public function reaches(User $other): bool
    {
        return $this->graph->placesOf($other)->contains(fn (Person $person): bool => $this->nearest($person) !== null);
    }

    /**
     * Someone who has agreed with the viewer; null when no path leads there any more.
     *
     * @return array{person: Person, shown: Person|Memorial, relation: string, hasWay: bool}|null
     */
    public function rowOf(User $other): ?array
    {
        $rows = $this->graph->placesOf($other)->map(fn (Person $person): ?array => $this->row($person))->filter();

        return $rows->firstWhere('hasWay', true);
    }

    /** @return array{person: Person, shown: Person|Memorial, relation: string, hasWay: bool}|null null when they may not be shown, or are no relative */
    private function row(Person $person): ?array
    {
        $face = $this->graph->face($person);
        $kin = $this->nearest($person);
        if ($face === null || ($kin === null && ! $this->graph->isInFamilyOf($face))) {
            return null;
        }

        return [
            'person' => $face, 'shown' => $this->graph->shown($face),
            'relation' => $kin?->name($person) ?? (string) __('kinship.relative'),
            'hasWay' => $kin !== null,
        ];
    }

    /**
     * From the viewer to someone, one generation at a time. A step nobody may be told of is null.
     *
     * @return list<array{person: Person, shown: Person|Memorial, relation: string|null}|null>|null null when there is nobody to show, no way, or it is the viewer
     */
    public function wayTo(string $slug): ?array
    {
        $person = $this->graph->find($slug);
        $kin = $person === null ? null : $this->nearest($person);
        if ($person === null || $kin === null || $kin->distance($person) === 0) {
            return null;
        }

        $ids = [];
        foreach ($kin->way($person) as ['id' => $id, 'isSibling' => $isSibling]) {
            $parent = $isSibling ? $this->sharedParent($ids[count($ids) - 1], $id) : null;
            // Up to the parent they share, and down again; never the same one twice in a row.
            if ($parent !== null && ! in_array($parent, $ids, true)) {
                $ids[] = $parent;
            }
            $ids[] = $id;
        }

        return array_map(function (int $id) use ($kin): ?array {
            $step = $this->graph->people->get($id);
            $face = $step === null ? null : $this->graph->face($step);

            return $step === null || $face === null ? null : ['person' => $face, 'shown' => $this->graph->shown($face), 'relation' => $kin->name($step)];
        }, $ids);
    }

    private function nearest(Person $person): ?Kinship
    {
        $best = null;
        foreach ($this->kin as $kin) {
            if ($kin->distance($person) !== null && ($best === null || $kin->distance($person) < $best->distance($person))) {
                $best = $kin;
            }
        }

        return $best;
    }

    /** One who may be shown, if either may. */
    private function sharedParent(int $one, int $two): ?int
    {
        $parents = fn (int $id) => ($person = $this->graph->people->get($id)) === null ? collect() : $this->graph->parentsOf($person);
        $shared = $parents($one)->whereIn('id', $parents($two)->pluck('id')->all());

        return ($shared->first(fn (Person $parent): bool => $this->graph->face($parent) !== null) ?? $shared->first())?->id;
    }
}
