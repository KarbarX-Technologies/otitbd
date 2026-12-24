<?php

namespace App\Support;

use App\Models\Person;

/**
 * Where everyone stands in the drawing of the whole tree. It starts from the oldest known
 * ancestor of the person in the middle (by the father where known) and goes down. Every branch
 * has a strip of the width to itself, so nothing overlaps. Nobody is drawn twice: a second
 * place, as when cousins marry, holds a small card that points to the first.
 *
 * Numbers only; the view draws them.
 */
class TreeLayout
{
    /** One person's column and one generation's row, in pixels. */
    public const COLUMN = 196;

    public const ROW = 400;

    /** How far below the top of a row the couple's line runs, and where the branches part. */
    public const LINE = 135;

    public const FORK = 364;

    /** @var list<array{person: Person, x: int, y: int, pointer: bool, family: bool}> x is the middle of the card; family: their own parents are not drawn */
    public array $cards = [];

    /** @var list<array{path: string, leaf: array{0: int, 1: int}|null}> */
    public array $branches = [];

    /** @var list<array<string, mixed>> the same people as a nested list */
    public array $nested = [];

    public int $width;

    public int $height;

    public int $generations = 0;

    /** @var array<int, true> */
    private array $drawn = [];

    public function __construct(private FamilyTree $tree, private Person $middle)
    {
        $top = $this->top($middle);
        $block = $this->measure($top);
        $this->place($block, 0, 0);
        $this->nested = [$this->listed($block)];
        $this->width = $block['width'];
        $this->height = $this->generations * self::ROW;
    }

    /** How many different people are drawn. */
    public function count(): int
    {
        return count($this->drawn);
    }

    /** Where someone stands, for scrolling them into view. */
    public function xOf(Person $person): int
    {
        foreach ($this->cards as $card) {
            if ($card['person']->id === $person->id && ! $card['pointer']) {
                return $card['x'];
            }
        }

        return intdiv($this->width, 2);
    }

    private function top(Person $person): Person
    {
        $seen = [];
        while (! isset($seen[$person->id])) {
            $seen[$person->id] = true;
            $person = $this->tree->parentsOf($person)->first() ?? $person;
        }

        return $person;
    }

    /**
     * A person with their partners and everyone below, and how wide that is.
     *
     * @return array{person: Person, pointer: bool, row: list<Person>, at: int, groups: list<array{partner: Person|null, children: list<array<string, mixed>>}>, width: int}
     */
    private function measure(Person $person): array
    {
        if (isset($this->drawn[$person->id])) {
            return ['person' => $person, 'pointer' => true, 'row' => [$person], 'at' => 0, 'groups' => [], 'width' => self::COLUMN];
        }
        $this->drawn[$person->id] = true;

        // Someone already drawn elsewhere is not drawn again beside this person.
        $partners = $this->tree->partnersOf($person)->reject(fn (Person $partner): bool => isset($this->drawn[$partner->id]))->values()->all();
        foreach ($partners as $partner) {
            $this->drawn[$partner->id] = true;
        }

        // With two or more partners the person stands between the first and the others.
        $row = count($partners) > 1 ? [$partners[0], $person, ...array_slice($partners, 1)] : [$person, ...$partners];
        $children = $this->tree->childrenOf($person);
        $groups = [];
        foreach ([...(count($partners) > 1 ? [$partners[0], null, ...array_slice($partners, 1)] : [null, ...$partners])] as $partner) {
            $theirs = $children->filter(fn (Person $child): bool => $partner === null
                ? $this->tree->parentsOf($child)->whereIn('id', array_map(fn (Person $known): int => $known->id, $partners))->isEmpty()
                : $this->tree->parentsOf($child)->contains('id', $partner->id));
            if ($theirs->isNotEmpty()) {
                $groups[] = ['partner' => $partner, 'children' => array_values($theirs->map(fn (Person $child): array => $this->measure($child))->all())];
            }
        }

        $below = array_sum(array_map(fn (array $group): int => (int) array_sum(array_column($group['children'], 'width')), $groups));

        return [
            'person' => $person, 'pointer' => false, 'row' => $row, 'at' => (int) array_search($person, $row, true),
            'groups' => $groups, 'width' => max(count($row) * self::COLUMN, $below),
        ];
    }

    /**
     * @param  array<string, mixed>  $block
     * @return int the middle of the block's own person
     */
    private function place(array $block, int $left, int $generation): int
    {
        $this->generations = max($this->generations, $generation + 1);
        $y = $generation * self::ROW;
        $start = $left + intdiv($block['width'] - count($block['row']) * self::COLUMN, 2) + intdiv(self::COLUMN, 2);
        $xs = [];
        foreach ($block['row'] as $i => $person) {
            $xs[$person->id] = $start + $i * self::COLUMN;
            $this->cards[] = ['person' => $person, 'x' => $xs[$person->id], 'y' => $y, 'pointer' => $block['pointer'],
                'family' => $i !== $block['at'] && $this->tree->parentsOf($person)->isNotEmpty()];
        }

        $own = $xs[$block['person']->id];
        $line = $y + self::LINE;
        // The line of each couple, with a pair of leaves only when they are spouses.
        foreach ($block['row'] as $i => $partner) {
            if ($i !== $block['at']) {
                $this->branches[] = [
                    'path' => "M$own {$line}H{$xs[$partner->id]}",
                    'leaf' => $this->tree->areSpouses($block['person'], $partner) ? [$this->stem($xs[$partner->id], $own), $line] : null,
                ];
            }
        }

        $below = array_sum(array_map(fn (array $group): int => (int) array_sum(array_column($group['children'], 'width')), $block['groups']));
        $at = $left + intdiv($block['width'] - $below, 2);
        foreach ($block['groups'] as $group) {
            $stem = $group['partner'] === null ? $own : $this->stem($xs[$group['partner']->id], $own);
            $fork = $y + self::FORK;
            // From a couple's line, or from under one person's card.
            $this->branches[] = ['path' => "M$stem ".($group['partner'] === null ? $fork - 24 : $line)."V$fork", 'leaf' => null];
            foreach ($group['children'] as $child) {
                $x = $this->place($child, $at, $generation + 1);
                $end = $y + self::ROW + $this->topOf($child);
                $this->branches[] = ['path' => "M$stem {$fork}Q$x $fork $x $end", 'leaf' => null];
                $at += $child['width'];
            }
        }

        return $own;
    }

    /**
     * Where a card's picture begins: an arch is taller than a leaf, and the middle one the tallest.
     *
     * @param  array<string, mixed>  $block
     */
    private function topOf(array $block): int
    {
        return match (true) {
            $block['pointer'] => 20,
            $this->tree->pageOf($block['person']) === null => 100,
            $block['person']->is($this->middle) => 8,
            default => 50,
        };
    }

    /** The middle of the gap beside a partner, on the side of the person they belong to. */
    private function stem(int $partner, int $own): int
    {
        return $partner + ($partner < $own ? 1 : -1) * intdiv(self::COLUMN, 2);
    }

    /**
     * @param  array<string, mixed>  $block
     * @return array<string, mixed>
     */
    private function listed(array $block): array
    {
        return [
            'person' => $block['person'],
            'partners' => array_values(array_filter($block['row'], fn (Person $person): bool => $person->id !== $block['person']->id)),
            'children' => array_merge(...array_map(fn (array $group): array => array_map($this->listed(...), $group['children']), $block['groups'])),
        ];
    }
}
