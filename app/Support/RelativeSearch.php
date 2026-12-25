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
            $kin = $this->nearest($person);
            if ($kin === null && ! $this->graph->isInFamilyOf($face)) {
                continue;
            }
            $shown = $this->graph->shown($face);
            $found[] = [
                'order' => [$at === 0 ? 0 : 1, $shown->name, $face->id],
                'person' => $face, 'shown' => $shown,
                'relation' => $kin?->name($person) ?? (string) __('kinship.relative'),
                'hasWay' => $kin !== null,
            ];
        }
        usort($found, fn (array $a, array $b): int => $a['order'] <=> $b['order']);

        return array_map(fn (array $row): array => array_diff_key($row, ['order' => true]), $found);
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
