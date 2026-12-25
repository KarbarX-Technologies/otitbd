<?php

namespace App\Support;

use App\Enums\Gender;
use App\Enums\KinWords;
use App\Models\Person;

/**
 * What one person calls each of the others: দাদা, ফুফাতো বোন. The shortest path through the tree
 * becomes a key such as "father.brother"; lang/{locale}/kinship.php has the words. Past the
 * longest known word the rest is put together step by step (দাদার বোন, শ্বশুরের ভাইয়ের স্ত্রী);
 * the cousins of a husband or wife are named through them (স্ত্রীর চাচাতো ভাই);
 * আত্মীয় only when no path leads there. It never guesses: জেঠা or কাকা only when the family
 * gave the order or both birth years are known.
 */
class Kinship
{
    /** @var array<int, list<string>> the steps from the person in the middle to each other one */
    private array $steps = [];

    /** @var array<string, string> */
    private array $words;

    /** @var array<int, int> the one just before each person on that path */
    private array $before = [];

    public function __construct(PeopleGraph $tree, Person $from, KinWords $set = KinWords::Dada)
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

    /** How many steps away they are; null when no path leads there. */
    public function distance(Person $person): ?int
    {
        return isset($this->steps[$person->id]) ? count($this->steps[$person->id]) : null;
    }

    /**
     * The path the word comes from, from $from to this person; none when no path leads there.
     *
     * @return list<array{id: int, isSibling: bool}> isSibling when they are a brother or sister of the one before
     */
    public function way(Person $person): array
    {
        $way = [];
        for ($id = isset($this->steps[$person->id]) ? $person->id : null; $id !== null; $id = $this->before[$id] ?? null) {
            $steps = $this->steps[$id];
            array_unshift($way, ['id' => $id, 'isSibling' => $steps !== [] && preg_match('/(brother|sister|sibling)$/', $steps[count($steps) - 1]) === 1]);
        }

        return $way;
    }

    /**
     * Whose side of the family they are on: father, mother or parent (not known which); husband,
     * wife or spouse; own for $from, their children, brothers and sisters.
     */
    public function side(Person $person): string
    {
        $first = $this->steps[$person->id][0] ?? '';

        return in_array($first, ['father', 'mother', 'parent', 'husband', 'wife', 'spouse'], true) ? $first : 'own';
    }

    /** Breadth first, blood before marriage, so the nearest relation wins. */
    private function walk(PeopleGraph $tree, Person $from): void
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
                        $age = $way !== 'siblingsOf' ? '' : match ($tree->isElder($next, $person)) {
                            true => 'elder-', false => 'younger-', null => '',
                        };
                        $this->steps[$next->id] = [...$steps, $age.$step];
                        $this->before[$next->id] = $person->id;
                        $queue[] = $next;
                    }
                }
            }
        }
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
     * The longest known word from the start, then each further step in turn.
     *
     * @param  list<string>  $steps
     */
    private function joined(array $steps): string
    {
        $known = 4;
        $name = $this->cousinOfPartner(array_slice($steps, 0, $known));
        if ($name === null) {
            $known = count($steps) - 1;
            while ($known > 1 && $this->word(array_slice($steps, 0, $known)) === null) {
                $known--;
            }
            $name = (string) $this->word(array_slice($steps, 0, $known));
        }

        foreach (array_slice($steps, $known) as $step) {
            $name = __('kinship.of', ['of' => self::possessive($name), 'word' => $this->word([$step])]);
        }

        return $name;
    }

    /**
     * স্ত্রীর চাচাতো ভাই. Null for anyone else, and when the set has no word for such a cousin
     * and only puts one together (বাবার ভাইয়ের ছেলে).
     *
     * @param  list<string>  $steps
     */
    private function cousinOfPartner(array $steps): ?string
    {
        if (preg_match('/^(husband|wife|spouse)\.(father|mother)\.(elder-|younger-)?(brother|sister|sibling)\.(son|daughter|child)$/', implode('.', $steps)) !== 1) {
            return null;
        }
        $cousin = array_slice($steps, 1);
        $word = $this->word($cousin);

        return $word === null || $word === $this->joined($cousin)
            ? null
            : __('kinship.of', ['of' => self::possessive((string) $this->word([$steps[0]])), 'word' => $word]);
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
