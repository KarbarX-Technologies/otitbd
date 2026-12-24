<?php

namespace App\Support;

use App\Enums\Gender;
use App\Enums\KinWords;
use App\Models\Person;

/**
 * What one person calls each of the others: দাদা, ফুফাতো বোন. The shortest path through the tree
 * becomes a key such as "father.brother"; lang/{locale}/kinship.php has the words. One step
 * past a known word is put together (দাদার বোন); anything further is আত্মীয়. It never guesses:
 * জেঠা or কাকা only when both birth years are known.
 */
class Kinship
{
    /** @var array<int, list<string>> the steps from the person in the middle to each other one */
    private array $steps = [];

    /** @var array<string, string> */
    private array $words;

    public function __construct(FamilyTree $tree, Person $from, KinWords $set = KinWords::Dada)
    {
        /** @var array<string, string> $common */
        $common = __('kinship.words');
        // An empty set (English) comes back as its key.
        $own = __('kinship.'.$set->value);
        $this->words = [...$common, ...(is_array($own) ? $own : [])];
        $this->walk($tree, $from);
    }

    /** What $from calls this person; null for $from. */
    public function name(Person $person): ?string
    {
        $steps = $this->steps[$person->id] ?? null;
        if ($steps === []) {
            return null;
        }

        return ($steps === null ? null : $this->word($steps) ?? $this->joined($steps)) ?? __('kinship.relative');
    }

    /** Breadth first, blood before marriage, so the nearest relation wins. */
    private function walk(FamilyTree $tree, Person $from): void
    {
        $this->steps = [$from->id => []];
        $queue = [$from];
        while ($queue !== []) {
            $person = array_shift($queue);
            $steps = $this->steps[$person->id];
            foreach ([
                ['parentsOf', 'father', 'mother', 'parent'],
                ['siblingsOf', 'brother', 'sister', 'sibling'],
                ['childrenOf', 'son', 'daughter', 'child'],
                ['spousesOf', 'husband', 'wife', 'spouse'],
            ] as [$way, $male, $female, $unknown]) {
                foreach ($tree->{$way}($person) as $next) {
                    if (! isset($this->steps[$next->id])) {
                        $step = match ($next->gender) {
                            Gender::Male => $male, Gender::Female => $female, null => $unknown,
                        };
                        $this->steps[$next->id] = [...$steps, $way === 'siblingsOf' ? self::age($next, $person).$step : $step];
                        $queue[] = $next;
                    }
                }
            }
        }
    }

    /** "elder-" or "younger-" than their brother or sister; nothing when a year is missing, "about" or the same. */
    private static function age(Person $person, Person $than): string
    {
        [$year, $about] = $person->bornIn();
        [$other, $otherAbout] = $than->bornIn();
        if ($year === null || $other === null || $about || $otherAbout || $year === $other) {
            return '';
        }

        return $year < $other ? 'elder-' : 'younger-';
    }

    /**
     * The word for this age when there is one, else the word for any age.
     *
     * @param  list<string>  $steps
     */
    private function word(array $steps): ?string
    {
        $key = implode('.', $steps);

        return $this->words[$key] ?? $this->words[str_replace(['elder-', 'younger-'], '', $key)] ?? null;
    }

    /**
     * A known word and one step more.
     *
     * @param  list<string>  $steps
     */
    private function joined(array $steps): ?string
    {
        $last = $this->word(array_slice($steps, -1));
        $before = $this->word(array_slice($steps, 0, -1));

        return $last === null || $before === null ? null : __('kinship.of', ['of' => self::possessive($before), 'word' => $last]);
    }

    /** দাদার, বোনের, ভাইয়ের; in English grandfather's. */
    public static function possessive(string $word): string
    {
        if (app()->getLocale() !== 'bn') {
            return $word."'s";
        }

        return $word.match (true) {
            preg_match('/[ইঈউঊওঔ]$/u', $word) === 1 => 'য়ের',
            preg_match('/[\x{0995}-\x{09B9}\x{09BC}\x{09CE}\x{09DC}-\x{09DF}\x{0982}]$/u', $word) === 1 => 'ের',
            default => 'র',
        };
    }
}
