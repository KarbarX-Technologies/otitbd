<?php

namespace App\Support;

use App\Enums\DatePrecision;
use App\Models\Person;
use Illuminate\Support\Collection;

/** Short lines about the people of a tree. Only what is recorded, and only people the viewer may see. */
class PersonWords
{
    /** @param  array<int, string>  $labels  what each person is called, by id */
    public function __construct(private FamilyTree $tree, private array $labels) {}

    public function name(Person $person): string
    {
        return $this->tree->shown($person)->name;
    }

    public function label(Person $person): string
    {
        return $this->labels[$person->id] ?? '';
    }

    public function isLiving(Person $person): bool
    {
        return $this->tree->shown($person)->is_living;
    }

    public function isYou(Person $person): bool
    {
        return $this->tree->you?->is($person) ?? false;
    }

    /** The address of their photo for the badge; null shows the letter. */
    public function photo(Person $person): ?string
    {
        return $this->tree->photoOf($person);
    }

    /** The first letter with its signs, for the badge. */
    public function initial(Person $person): string
    {
        preg_match('/^\p{L}(?:\x{09CD}\p{L})*\p{M}*/u', $this->name($person), $letter);

        return $letter[0] ?? '';
    }

    /** শ্বশুর · আনু. ৬১ বছর · ৩ সন্তান; for someone who has passed away, the years they lived */
    public function line(Person $person, bool $withLabel = true): string
    {
        return implode(' · ', array_filter([
            $withLabel || $this->isYou($person) ? $this->label($person) : '',
            $this->isLiving($person) ? '' : (string) __('tree.passed'),
            $this->life($person),
            $this->childCount($person),
        ]));
    }

    /** শ্বশুর · ১৯৩৮ – ২০১৬, for a narrow card */
    public function brief(Person $person): string
    {
        return implode(' · ', array_filter([$this->label($person), $this->life($person)]));
    }

    /** চাচা · প্রয়াত, for a phone's card */
    public function role(Person $person): string
    {
        return implode(' · ', array_filter([$this->label($person), $this->isLiving($person) ? '' : (string) __('tree.passed')]));
    }

    /** The age of someone living, the years of someone who has passed away; empty when not known. */
    public function life(Person $person): string
    {
        $shown = $this->tree->shown($person);
        if ($shown->is_living) {
            return Age::of($shown)?->text() ?? '';
        }
        $year = fn (?int $year, ?DatePrecision $precision): ?string => $year === null ? null
            : ($precision === DatePrecision::About ? __('search.about_year', ['year' => $this->number($year)]) : $this->number($year));
        [$born, $died] = [$year($shown->birth_year, $shown->birth_precision), $year($shown->death_year, $shown->death_precision)];

        return match (true) {
            $born !== null && $died !== null => $born.' – '.$died,
            $died !== null => __('search.died_year', ['year' => $died]),
            $born !== null => __('search.born_year', ['year' => $born]),
            default => '',
        };
    }

    public function childCount(Person $person): string
    {
        return $this->count('tree.children_count', $this->tree->childrenOf($person)->count());
    }

    /** Parents, husband or wife, and children, each only when recorded. */
    public function about(Person $person): string
    {
        $parents = $this->tree->parentsOf($person);
        $spouses = $this->tree->spousesOf($person);
        $children = $this->tree->childrenOf($person);

        return implode(' ', array_filter([
            $parents->isEmpty() ? '' : __('tree.about_'.($parents->count() > 1 ? 'parents' : match ($parents->firstOrFail()->gender?->value) {
                'male' => 'father', 'female' => 'mother', default => 'parent'
            }), ['names' => $this->names($parents)]),
            $spouses->isEmpty() ? '' : __('tree.about_'.match ($spouses->firstOrFail()->gender?->value) {
                'male' => 'husband', 'female' => 'wife', default => 'spouse'
            }, ['names' => $this->names($spouses)]),
            $children->isEmpty() ? '' : __('tree.about_children', ['names' => $this->names($children)]),
        ]));
    }

    /**
     * করিম ও সালমা; রহিম, করিম ও সালমা.
     *
     * @param  Collection<int, Person>  $people
     */
    public function names(Collection $people): string
    {
        $names = array_values($people->map($this->name(...))->all());
        $last = array_pop($names);

        return $names === [] ? (string) $last : __('tree.and', ['first' => implode(', ', $names), 'last' => (string) $last]);
    }

    /**
     * The line of descent, a name or a couple for each generation.
     *
     * @return list<string>
     */
    public function steps(TreeLayout $layout, Person $person): array
    {
        return array_map(fn (array $step): string => $this->names(new Collection($step)), $layout->steps($person));
    }

    /** ৩য় প্রজন্ম, counted from 1. */
    public function generation(int $number): string
    {
        $names = __('tree.generation');

        return is_array($names) && isset($names[$number]) ? $names[$number] : __('tree.generation_more', ['number' => $this->number($number)]);
    }

    /** A counted phrase; nothing for none. */
    public function count(string $key, int $count): string
    {
        return $count === 0 ? '' : trans_choice($key, $count, ['count' => $this->number($count)]);
    }

    public function number(int $number): string
    {
        return Numerals::localize($number, app()->getLocale());
    }
}
