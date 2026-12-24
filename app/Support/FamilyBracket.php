<?php

namespace App\Support;

use App\Enums\Relation;
use App\Models\Occasion;
use App\Models\Person;

/**
 * Two families in one drawing, like the fixtures of a tournament: a couple in the middle, the
 * parents of each on their own side, and the grandparents furthest out. Brothers and sisters hang
 * under the parents they share. Someone with no partner stands between their father and mother.
 *
 * Only two generations up, so it stays small in a tree of any size: choosing someone else draws
 * the same around them. Places are numbers only; the view draws them.
 *
 * @phpstan-type Above array{of: Person, parents: list<Person>, siblings: list<Person>}
 * @phpstan-type Half array{of: Person, parents: list<Person>, siblings: list<Person>, above: list<Above>, missing: Relation|null}
 */
class FamilyBracket
{
    /** A card's width, from one column to the next, one person's row, and the space for a label above a card, in pixels. */
    public const CARD = 212;

    public const COLUMN = 262;

    public const ROW = 52;

    public const LABEL = 26;

    public ?Person $partner;

    /** @var list<Person> */
    public array $otherPartners;

    /** @var list<Person> the couple, the husband first, or one person */
    public array $middle;

    /** @var array{0: Half, 1: Half} left and right */
    public array $halves;

    /** @var list<Person> theirs together, and those whose other parent is not known */
    public array $children;

    /** @var list<Person> of someone with no partner; a couple's are in the halves */
    public array $siblings = [];

    /** @var list<array{people: list<Person>, x: int, y: int, isMiddle: bool}> */
    public array $cards = [];

    /** @var list<array{text: string, x: int, y: int, isTitle: bool}> */
    public array $labels = [];

    /** @var list<array{to: Person, as: Relation, x: int, y: int}> parents nobody has added, for those who may */
    public array $places = [];

    /** @var list<array{path: string, isChosen: bool, isEmpty: bool}> */
    public array $lines = [];

    public int $width = 4 * self::COLUMN + self::CARD;

    public int $height = 0;

    public function __construct(private FamilyTree $tree, public Person $chosen, ?Person $with = null, public ?Occasion $list = null)
    {
        $partners = $tree->partnersOf($chosen);
        $this->partner = $partners->firstWhere('id', $with?->id) ?? $partners->first();
        $partner = $this->partner;
        $this->otherPartners = array_values($partners->reject(fn (Person $person): bool => $person->id === $partner?->id)->all());
        $this->children = array_values($tree->childrenOf($chosen)->filter(function (Person $child) use ($partner): bool {
            $parents = $this->tree->parentsOf($child);

            return $partner === null || $parents->count() < 2 || $parents->contains('id', $partner->id);
        })->all());

        if ($partner === null) {
            $this->middle = [$chosen];
            $this->siblings = array_values($tree->siblingsOf($chosen)->all());
            $parents = array_values($tree->parentsOf($chosen)->all());
            // A mother alone keeps to her own side.
            [$left, $right] = count($parents) === 1 && $parents[0]->gender?->value === 'female' ? [[], $parents] : [array_slice($parents, 0, 1), array_slice($parents, 1, 1)];
            $this->halves = [$this->half($chosen, $left, [], Relation::Father), $this->half($chosen, $right, [], Relation::Mother)];
        } else {
            $isLeft = $chosen->gender === $partner->gender ? $chosen->id < $partner->id : $chosen->gender?->value === 'male' || $partner->gender?->value === 'female';
            $this->middle = $isLeft ? [$chosen, $partner] : [$partner, $chosen];
            [$one, $two] = $this->middle;
            $this->halves = [$this->familyHalf($one), $this->familyHalf($two)];
        }
        $this->place();
    }

    /** The address with this person chosen. The two in the middle stay together. */
    public function url(Person $person): string
    {
        $isPartner = $person->id === $this->partner?->id;

        return $this->tree->url('memorials.family.both', ['person' => $person->slug, ...($isPartner ? ['with' => $this->chosen->slug] : []), ...$this->listKey()]);
    }

    /** The address with another husband or wife of the chosen one beside them. */
    public function urlWith(Person $partner): string
    {
        return $this->tree->url('memorials.family.both', ['person' => $this->chosen->slug, 'with' => $partner->slug, ...$this->listKey()]);
    }

    /** @return array<string, string> the guest list being filled, kept in every address */
    public function listKey(): array
    {
        return $this->list === null ? [] : ['list' => $this->list->slug];
    }

    /** কামাল আহমেদের বাবা-মা, or whose brothers and sisters. */
    public function label(string $key, Person $person): string
    {
        return __('tree.'.$key, ['of' => Kinship::possessive($this->tree->shown($person)->name)]);
    }

    /** @return Half */
    private function familyHalf(Person $person): array
    {
        return $this->half($person, array_values($this->tree->parentsOf($person)->all()), array_values($this->tree->siblingsOf($person)->all()), Relation::Father);
    }

    /**
     * @param  list<Person>  $parents
     * @param  list<Person>  $siblings
     * @return Half
     */
    private function half(Person $of, array $parents, array $siblings, Relation $first): array
    {
        return [
            'of' => $of, 'parents' => $parents, 'siblings' => $siblings,
            'above' => array_map(fn (Person $parent): array => [
                'of' => $parent,
                'parents' => array_values($this->tree->parentsOf($parent)->all()),
                'siblings' => array_values($this->tree->siblingsOf($parent)->all()),
            ], $parents),
            'missing' => $parents === [] && $this->tree->homeFor($of) !== null ? $first : null,
        ];
    }

    /** The grandparents first: their height says where the middle is. */
    private function place(): void
    {
        $centres = [];
        foreach ($this->halves as $side => $half) {
            $y = self::LABEL + 4;
            foreach ($half['above'] as $i => $above) {
                if ($above['parents'] === []) {
                    continue;
                }
                $x = $side === 0 ? 0 : 4 * self::COLUMN;
                $this->title($this->label('bracket_parents', $above['of']), $x, $y);
                $this->card($above['parents'], $x, $y);
                $centres[$side][$i] = $y + intdiv(self::tall($above['parents']), 2);
                $y = $this->hang($above['siblings'], $this->label('bracket_siblings', $above['of']), $x, $y + self::tall($above['parents'])) + self::LABEL + 14;
            }
        }
        $all = array_merge(...array_map(array_values(...), array_values($centres)));
        $middle = $all === [] ? 0 : intdiv(min($all) + max($all), 2) - self::ROW - 1;
        $top = max(self::LABEL + 4, $middle);

        foreach ($this->halves as $side => $half) {
            $this->placeHalf($half, $side, $top, $centres[$side] ?? []);
        }

        $x = 2 * self::COLUMN;
        $this->card($this->middle, $x, $top, true);
        $end = $this->hang($this->children, trans_choice('tree.children_count', count($this->children), ['count' => Numerals::localize(count($this->children), app()->getLocale())]), $x, $top + self::tall($this->middle));
        $this->hang($this->siblings, $this->label('bracket_siblings', $this->chosen), $x, $end);
    }

    /**
     * @param  Half  $half
     * @param  array<int, int>  $centres  the middle of each grandparents' card, by whose parents they are
     */
    private function placeHalf(array $half, int $side, int $top, array $centres): void
    {
        $isLeft = $side === 0;
        $x = ($isLeft ? 1 : 3) * self::COLUMN;
        // From the card's inner edge to the row of the one in the middle whose parents they are.
        $from = $isLeft ? $x + self::CARD : $x;
        $to = 2 * self::COLUMN + ($isLeft ? 0 : self::CARD);
        $row = $top + 1 + intdiv(self::ROW, 2) + (count($this->middle) > 1 ? $side * self::ROW : 0);
        $isChosen = $half['of']->id === $this->chosen->id;

        if ($half['parents'] === []) {
            if ($half['missing'] !== null) {
                $this->title($this->partner === null ? $half['missing']->label(null) : $this->label('bracket_parents', $half['of']), $x, $top);
                $this->places[] = ['to' => $half['of'], 'as' => $half['missing'], 'x' => $x, 'y' => $top];
                $this->height = max($this->height, $top + self::ROW + 2);
                $this->line($from, $top + 1 + intdiv(self::ROW, 2), $to, $row, false, true);
            }

            return;
        }

        $this->title($this->partner === null ? $this->sideOf($half['parents'][0]) : $this->label('bracket_parents', $half['of']), $x, $top);
        $this->card($half['parents'], $x, $top);
        $this->line($from, $top + intdiv(self::tall($half['parents']), 2), $to, $row, $isChosen);
        $this->hang($half['siblings'], $this->label('bracket_siblings', $half['of']), $x, $top + self::tall($half['parents']));
        foreach ($centres as $i => $centre) {
            $this->line($isLeft ? self::CARD : 4 * self::COLUMN, $centre, $isLeft ? $x : $x + self::CARD, $top + 1 + intdiv(self::ROW, 2) + $i * self::ROW, false);
        }
    }

    private function sideOf(Person $parent): string
    {
        return __('tree.bracket_side_'.($parent->gender->value ?? 'unknown'));
    }

    private function title(string $text, int $x, int $y): void
    {
        $this->labels[] = ['text' => $text, 'x' => $x, 'y' => $y - self::LABEL, 'isTitle' => true];
    }

    /** @param  list<Person>  $people */
    private function card(array $people, int $x, int $y, bool $isMiddle = false): void
    {
        $this->cards[] = ['people' => $people, 'x' => $x, 'y' => $y, 'isMiddle' => $isMiddle];
        $this->height = max($this->height, $y + self::tall($people));
    }

    /**
     * People under a card, on a short line. Nothing for nobody.
     *
     * @param  list<Person>  $people
     * @return int where the last card ends
     */
    private function hang(array $people, string $label, int $x, int $y): int
    {
        if ($people === []) {
            return $y;
        }
        $this->lines[] = ['path' => 'M'.($x + 18)." {$y}v".self::LABEL, 'isChosen' => false, 'isEmpty' => false];
        $this->labels[] = ['text' => $label, 'x' => $x + 28, 'y' => $y + 3, 'isTitle' => false];
        $this->card($people, $x, $y + self::LABEL);

        return $y + self::LABEL + self::tall($people);
    }

    private function line(int $x, int $y, int $toX, int $toY, bool $isChosen, bool $isEmpty = false): void
    {
        $this->lines[] = ['path' => "M$x {$y}H".intdiv($x + $toX, 2)."V{$toY}H$toX", 'isChosen' => $isChosen, 'isEmpty' => $isEmpty];
    }

    /** @param  list<Person>  $people */
    private static function tall(array $people): int
    {
        return count($people) * self::ROW + 2;
    }
}
