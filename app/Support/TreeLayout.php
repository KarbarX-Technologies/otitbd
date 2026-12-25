<?php

namespace App\Support;

use App\Models\Person;
use Illuminate\Support\Collection;

/**
 * The whole tree as branches: the eldest known couple, then each of their children as a branch,
 * one open at a time. Works for any number of generations. Nobody is placed twice: a second
 * place, as when cousins marry, is a pointer to the first.
 *
 * The phone draws everyone as cards under each other that fold, a computer as a column for each generation.
 * Places are numbers only; the views draw them.
 *
 * @phpstan-type Block array{person: Person, pointer: bool, generation: int, partners: list<Person>, groups: list<array{partner: Person|null, children: list<array<string, mixed>>}>}
 * @phpstan-type Card array{people: list<Person>, pointer: bool, generation: int, x: int, y: int}
 */
class TreeLayout
{
    /** A card's width, the gap to the next generation, one person's row and the gap between cards, in pixels. */
    public const CARD = 212;

    public const COLUMN = 246;

    public const ROW = 52;

    public const GAP = 10;

    /** The eldest known person, and the ones they had children with or married. */
    public Person $top;

    /** @var Block */
    public array $root;

    /** @var list<Block> the children of the eldest couple */
    public array $branches = [];

    /** @var Block|null */
    public ?array $open = null;

    public int $generations = 0;

    /** @var list<Card> */
    public array $cards = [];

    /** @var list<array{path: string, to: Person, open: bool}> a line to each card but the first */
    public array $lines = [];

    public int $width;

    public int $height = 0;

    /** @var array<int, Person> everyone in this drawing, by id */
    private array $drawn = [];

    /** @var array<int, int|null> for each person, the one the line reaches them through: a parent, or for someone married in, their partner */
    private array $through = [];

    /** @var array<int, true> those who stand beside their partner */
    private array $beside = [];

    /** @var array<int, int> the generation of each person, from 0 */
    private array $generation = [];

    /** Whose line the phone draws in gold: the viewer's, or the page's own person's. */
    public Person $self;

    /** @var array<int, true> everyone born into that line: up from them, and all below */
    private array $ownLine = [];

    /** @var array<int, true> those the phone does not leave behind a closed fold */
    private array $inSight = [];

    public function __construct(private FamilyTree $tree, Person $selected, ?Person $top = null)
    {
        foreach (array_filter([$top, self::startOf($tree), self::eldestOf($tree, $selected)]) as $start) {
            $this->measureFrom($start);
            if ($this->has($selected)) {
                break;
            }
        }

        $this->branches = array_merge([], ...array_column($this->root['groups'], 'children'));
        $this->open = $this->branchOf($selected) ?? ($tree->you !== null ? $this->branchOf($tree->you) : null) ?? $this->branches[0] ?? null;
        $this->place();
        $this->width = $this->generations * self::COLUMN - (self::COLUMN - self::CARD);

        $this->self = array_find([$tree->you, $tree->root], fn (?Person $person): bool => $person !== null && $this->has($person)) ?? $selected;
        $line = array_fill_keys(array_column($this->trail($this->self), 'id'), true);
        $this->inSight = $line + array_fill_keys(array_column($this->trail($selected), 'id'), true);
        $this->markOwn($this->root, $line, false);
    }

    /**
     * Where the page's own tree starts: the eldest on the person's own side, or on the side of
     * a partner when none of the person's parents are known.
     */
    public static function startOf(FamilyTree $tree): ?Person
    {
        if ($tree->root === null) {
            return null;
        }
        if ($tree->parentsOf($tree->root)->isEmpty()) {
            $partner = $tree->partnersOf($tree->root)->first(fn (Person $partner): bool => $tree->parentsOf($partner)->isNotEmpty());
            if ($partner !== null) {
                return self::eldestOf($tree, $partner);
            }
        }

        return self::eldestOf($tree, $tree->root);
    }

    /** Up from this person, by the father where known. */
    public static function eldestOf(FamilyTree $tree, Person $person): Person
    {
        $seen = [];
        while (! isset($seen[$person->id])) {
            $seen[$person->id] = true;
            $person = $tree->parentsOf($person)->first() ?? $person;
        }

        return $person;
    }

    public function has(Person $person): bool
    {
        return isset($this->drawn[$person->id]);
    }

    /** @return Collection<int, Person> everyone in this drawing, once */
    public function people(): Collection
    {
        return new Collection($this->drawn);
    }

    public function count(): int
    {
        return count($this->drawn);
    }

    /** A parent who is known but not in this drawing: the way to the other side of the family. */
    public function otherFamily(Person $person): ?Person
    {
        return $this->tree->parentsOf($person)->first(fn (Person $parent): bool => ! $this->has($parent));
    }

    /** Is this the page's own side, or one the visitor went over to? */
    public function isOwnSide(): bool
    {
        return self::startOf($this->tree)?->id === $this->top->id;
    }

    /** The address with this person chosen, in this same drawing. Without the panel only their branch is opened. */
    public function url(Person $person, bool $panel = true): string
    {
        return $this->tree->url('memorials.family.tree', [
            'person' => $person->slug,
            ...($panel ? [] : ['view' => 'branch']),
            ...($this->isOwnSide() ? [] : ['top' => $this->top->slug]),
        ]);
    }

    /**
     * Is this the branch that is open?
     *
     * @param  Block  $block
     */
    public function isOpen(array $block): bool
    {
        return $this->open !== null && ! $block['pointer'] && $block['person']->id === $this->open['person']->id;
    }

    /** Was this person born into the line drawn in gold? */
    public function isOwnLine(Person $person): bool
    {
        return isset($this->ownLine[$person->id]);
    }

    /**
     * The groups of children the phone draws under a card, each with whose they are. With one
     * partner at most, everyone is in one group, as on a computer.
     *
     * @param  Block  $block
     * @return list<array{partner: Person|null, couples: list<Block>, singles: list<Block>, count: int, key: string, open: bool}>
     */
    public function folds(array $block): array
    {
        $groups = $block['groups'];
        if (count($block['partners']) === 1) {
            $groups = [['partner' => $block['partners'][0], 'children' => array_merge([], ...array_column($groups, 'children'))]];
        }
        // Children whose other parent is not known come straight below the person.
        usort($groups, fn (array $a, array $b): int => ($a['partner'] === null ? 0 : 1) <=> ($b['partner'] === null ? 0 : 1));

        return array_map(function (array $group) use ($block): array {
            /** @var list<Block> $children */
            $children = $group['children'];
            $hasFamily = fn (array $child): bool => $child['partners'] !== [] || $child['groups'] !== [];

            return [
                'partner' => $group['partner'],
                'couples' => array_values(array_filter($children, $hasFamily)),
                'singles' => array_values(array_filter($children, fn (array $child): bool => ! $hasFamily($child))),
                'count' => count($children),
                'key' => $block['person']->slug.'-'.$group['partner']?->slug,
                'open' => in_array($this->self->id, [$block['person']->id, $group['partner']?->id], true)
                    || array_any($children, fn (array $child): bool => ! $child['pointer'] && isset($this->inSight[$child['person']->id])),
            ];
        }, $groups);
    }

    /** @return Collection<int, Person> everyone drawn in this generation, counted from 0 */
    public function ofGeneration(int $generation): Collection
    {
        return $this->people()->filter(fn (Person $person): bool => $this->generation[$person->id] === $generation);
    }

    /**
     * The branch's people, the ones married in included.
     *
     * @param  Block  $block
     * @return Collection<int, Person>
     */
    public function peopleOf(array $block): Collection
    {
        return $this->people()->filter(fn (Person $person): bool => ! $block['pointer'] && $this->headOf($person) === $block['person']->id);
    }

    /**
     * The line of descent: from the eldest, parent by parent, to this person. Someone married in
     * comes last, after their partner. The eldest one's partner is in it when they are a parent of the next.
     *
     * @return list<Person>
     */
    public function trail(Person $person): array
    {
        $trail = [];
        for ($id = $this->has($person) ? $person->id : null; $id !== null; $id = $this->through[$id]) {
            array_unshift($trail, $this->drawn[$id]);
        }
        if (isset($trail[1]) && ! isset($this->beside[$trail[1]->id])) {
            $parents = $this->tree->parentsOf($trail[1]);
            array_splice($trail, 1, 0, array_values(array_filter($this->root['partners'], fn (Person $partner): bool => $parents->contains('id', $partner->id))));
        }

        return $trail;
    }

    /**
     * The same line as steps, one for each generation, with the couple together where the line holds both.
     *
     * @return list<list<Person>>
     */
    public function steps(Person $person): array
    {
        $steps = [];
        foreach ($this->trail($person) as $one) {
            $steps[$this->generation[$one->id]][] = $one;
        }

        return array_values($steps);
    }

    private function measureFrom(Person $top): void
    {
        $this->drawn = $this->through = $this->beside = $this->generation = [];
        $this->generations = 0;
        $this->top = $top;
        $this->root = $this->measure($top, 0, null);
    }

    /**
     * A person with their partners and everyone below.
     *
     * @return Block
     */
    private function measure(Person $person, int $generation, ?Person $parent): array
    {
        $this->generations = max($this->generations, $generation + 1);
        if ($this->has($person)) {
            return ['person' => $person, 'pointer' => true, 'generation' => $generation, 'partners' => [], 'groups' => []];
        }
        $this->put($person, $generation, $parent);

        // Someone already drawn elsewhere is not drawn again beside this person.
        $partners = array_values($this->tree->partnersOf($person)->reject($this->has(...))->all());
        foreach ($partners as $partner) {
            $this->put($partner, $generation, $person);
            $this->beside[$partner->id] = true;
        }

        $children = $this->tree->childrenOf($person);
        $known = array_map(fn (Person $partner): int => $partner->id, $partners);
        $groups = [];
        foreach ([...$partners, null] as $partner) {
            $theirs = $children->filter(fn (Person $child): bool => $partner === null
                ? $this->tree->parentsOf($child)->whereIn('id', $known)->isEmpty()
                : $this->tree->parentsOf($child)->contains('id', $partner->id));
            if ($partner !== null || $theirs->isNotEmpty()) {
                $groups[] = ['partner' => $partner, 'children' => array_values($theirs->map(fn (Person $child): array => $this->measure($child, $generation + 1, $person))->all())];
            }
        }

        return ['person' => $person, 'pointer' => false, 'generation' => $generation, 'partners' => $partners, 'groups' => $groups];
    }

    /**
     * @param  Block  $block
     * @param  array<int, true>  $line
     */
    private function markOwn(array $block, array $line, bool $isBelow): void
    {
        if ($block['pointer']) {
            return;
        }
        $id = $block['person']->id;
        if ($isBelow || isset($line[$id])) {
            $this->ownLine[$id] = true;
        }
        foreach ($block['groups'] as $group) {
            $isTheirs = $isBelow || in_array($this->self->id, [$id, $group['partner']?->id], true);
            foreach ($group['children'] as $child) {
                /** @var Block $child */
                $this->markOwn($child, $line, $isTheirs);
            }
        }
    }

    private function put(Person $person, int $generation, ?Person $through): void
    {
        $this->drawn[$person->id] = $person;
        $this->generation[$person->id] = $generation;
        $this->through[$person->id] = $through?->id;
    }

    /** The child of the eldest couple this person's line comes through. */
    private function headOf(Person $person): ?int
    {
        $id = $person->id;
        while (($up = $this->through[$id] ?? null) !== null && $up !== $this->top->id) {
            $id = $up;
        }

        return $up === null || isset($this->beside[$id]) ? null : $id;
    }

    /** @return Block|null */
    private function branchOf(Person $person): ?array
    {
        $head = $this->headOf($person);
        foreach ($this->branches as $branch) {
            if (! $branch['pointer'] && $branch['person']->id === $head) {
                return $branch;
            }
        }

        return null;
    }

    /** A column for each generation: every branch, then only the open one. Each family stands as near its parents as there is room. */
    private function place(): void
    {
        $heights = array_map($this->tall(...), $this->branches);
        $all = max($this->tall($this->root), array_sum($heights) + self::GAP * max(0, count($heights) - 1));
        $root = $this->card($this->root, intdiv($all - $this->tall($this->root), 2));

        $row = [];
        foreach ($this->stack([[$this->root, $root]]) as [$block, $y]) {
            $isOpen = $this->isOpen($block);
            $this->line($this->root, $root, $block, $y, $isOpen);
            if ($isOpen) {
                $row = [[$block, $y]];
            }
        }
        while ($row !== []) {
            $next = $this->stack($row);
            foreach ($next as [$block, $y, $parent, $from]) {
                $this->line($parent, $from, $block, $y, true);
            }
            $row = $next;
        }
    }

    /**
     * The children of these cards, one under the other.
     *
     * @param  list<array{0: Block, 1: int}>  $parents  each with its top edge
     * @return list<array{0: Block, 1: int, 2: Block, 3: int}> each child with its top edge, its parent and theirs
     */
    private function stack(array $parents): array
    {
        $placed = [];
        $free = 0;
        foreach ($parents as [$parent, $from]) {
            /** @var list<Block> $children */
            $children = array_merge([], ...array_column($parent['groups'], 'children'));
            if ($children === []) {
                continue;
            }
            $tall = array_sum(array_map($this->tall(...), $children)) + self::GAP * (count($children) - 1);
            $y = max($free, $from + intdiv($this->tall($parent) - $tall, 2));
            foreach ($children as $child) {
                $placed[] = [$child, $this->card($child, $y), $parent, $from];
                $y += $this->tall($child) + self::GAP;
            }
            $free = $y + self::GAP;
        }

        return $placed;
    }

    /** @param  Block  $block */
    private function tall(array $block): int
    {
        return (1 + count($block['partners'])) * self::ROW + 2;
    }

    /** @param  Block  $block */
    private function card(array $block, int $y): int
    {
        $this->cards[] = ['people' => [$block['person'], ...$block['partners']], 'pointer' => $block['pointer'], 'generation' => $block['generation'], 'x' => $block['generation'] * self::COLUMN, 'y' => $y];
        $this->height = max($this->height, $y + $this->tall($block));

        return $y;
    }

    /**
     * From the couple to the child's own row; with more than one partner, from the row of the child's other parent.
     *
     * @param  Block  $parent
     * @param  Block  $child
     */
    private function line(array $parent, int $from, array $child, int $y, bool $open): void
    {
        $start = $from + intdiv($this->tall($parent), 2);
        if (count($parent['partners']) > 1) {
            $other = array_search(true, array_map(fn (Person $partner): bool => $this->tree->parentsOf($child['person'])->contains('id', $partner->id), $parent['partners']), true);
            $start = $from + 1 + intdiv(self::ROW, 2) + ($other === false ? 0 : ((int) $other + 1) * self::ROW);
        }
        $x = $parent['generation'] * self::COLUMN + self::CARD;
        $to = $child['generation'] * self::COLUMN;
        $middle = intdiv($x + $to, 2);
        $end = $y + 1 + intdiv(self::ROW, 2);
        $this->lines[] = ['path' => "M$x {$start}C$middle $start $middle $end $to $end", 'to' => $child['person'], 'open' => $open];
    }
}
