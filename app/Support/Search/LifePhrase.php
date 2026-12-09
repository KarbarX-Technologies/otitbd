<?php

namespace App\Support\Search;

/**
 * A vague memory typed in the search box, read into a name and limits, so a grandchild can
 * find someone from what the family still remembers:
 *
 *   "karim died around 1950", "করিম ১৯৫০ সালের দিকে মারা যান"   → died 1945–1955
 *   "প্রায় ২০ বছর আগে মারা গেছেন", "20 bochor age"              → died about 2006
 *   "age around 50", "৫০ বছর বয়সে"                              → age at death 45–55
 *   "on shornoghosh village", "স্বর্ণঘোষ গ্রামের"               → village স্বর্ণঘোষ
 *
 * A number counts only beside a word that says what it is (died, born, years ago, age); a
 * four-digit year alone may be the birth or the death. "Around" widens a year or an age by
 * 5 (decided 2026-12-09); without it a count of years or an age allows 1 either way, since
 * people round. Words are compared as typed after SoundKey::plain(), in Bangla, English and
 * the common Banglish spellings. Modelled on Guptodhan's PricePhrase.
 */
final class LifePhrase
{
    private const int AROUND = 5;

    private const int LOOSE = 1;

    private const int OLDEST_YEAR = 1800;

    private const int OLDEST_AGE = 130;

    private const array AROUND_WORDS = ['around', 'about', 'approx', 'approximately', 'circa', 'roughly', 'nearly', 'almost',
        'প্রায়', 'praay', 'pray', 'prai', 'আনুমানিক', 'anumanik', 'কাছাকাছি', 'kachakachi', 'দিকে', 'dike', 'মতো', 'মত', 'moto'];

    private const array DIED_WORDS = ['died', 'die', 'dead', 'death', 'passed', 'away', 'expired',
        'মারা', 'mara', 'গেছেন', 'গেছে', 'গেলেন', 'যান', 'gesen', 'gechen', 'geche', 'gese', 'gelen', 'jan',
        'মৃত্যু', 'মৃত্যুবরণ', 'mrittu', 'mrityu', 'mittu', 'ইন্তেকাল', 'ইন্তিকাল', 'intekal', 'প্রয়াত', 'proyato', 'করেন', 'koren'];

    private const array BORN_WORDS = ['born', 'birth', 'জন্ম', 'জন্মগ্রহণ', 'জন্মেছেন', 'jonmo', 'jonmechen'];

    private const array AGE_BEFORE = ['age', 'aged', 'বয়স', 'বয়সে', 'boyos', 'boyosh', 'boyosh', 'boyshe', 'boyoshe', 'boyose'];

    private const array AGE_AFTER = ['old', 'বয়সে', 'বয়সী', 'boyoshe', 'boyose', 'boyshe', 'boyoshi'];

    private const array YEAR_WORDS = ['year', 'years', 'yr', 'yrs', 'বছর', 'বছরের', 'bochor', 'bochhor', 'bosor', 'bocor',
        'সাল', 'সালে', 'সালের', 'sal', 'saal', 'sale', 'saale', 'saler'];

    private const array AGO_WORDS = ['ago', 'আগে', 'আগের', 'age', 'agey', 'aage', 'পূর্বে', 'purbe'];

    private const array VILLAGE_WORDS = ['village', 'vill', 'gram', 'grame', 'gramer', 'গ্রাম', 'গ্রামে', 'গ্রামের'];

    /** Forms of "village" that say "of the village": its name comes before it. */
    private const array VILLAGE_OF = ['gramer', 'grame', 'গ্রামের', 'গ্রামে'];

    private const array FILLER = ['in', 'on', 'at', 'of', 'from', 'the', 'a', 'who', 'was', 'is', 'and', 'er', 'এর', 'e', 'এ',
        'থেকে', 'theke', 'ও', 'হয়', 'hoy', 'my', 'আমার', 'amar'];

    private const array PLACE_BEFORE = ['in', 'on', 'at', 'of', 'from', 'থেকে', 'theke'];

    /**
     * @param  list<string>  $name  the words left to look for in names
     * @param  array{0: int, 1: int}|null  $died  death year range
     * @param  array{0: int, 1: int}|null  $born  birth year range
     * @param  array{0: int, 1: int}|null  $either  a year that may be the birth or the death
     * @param  array{0: int, 1: int}|null  $age  age at death range
     */
    private function __construct(
        public readonly array $name,
        public readonly ?string $village,
        public readonly ?array $died,
        public readonly ?array $born,
        public readonly ?array $either,
        public readonly ?array $age,
    ) {}

    public static function read(string $text, int $thisYear): self
    {
        $words = SoundKey::words($text);
        $used = [];
        $ranges = ['died' => null, 'born' => null, 'either' => null, 'age' => null];

        foreach ($words as $at => $word) {
            if (! ctype_digit($word)) {
                continue;
            }

            $used[$at] = true;
            $n = (int) $word;
            $around = self::near($words, self::AROUND_WORDS, $at - 2, $at + 3);
            $born = self::near($words, self::BORN_WORDS, $at - 3, $at + 3);
            $next = $at + 1 + (int) self::is($words[$at + 1] ?? '', self::YEAR_WORDS);

            if (strlen($word) === 4 && $n >= self::OLDEST_YEAR && $n <= $thisYear) {
                $kind = $born ? 'born' : (self::near($words, self::DIED_WORDS, $at - 3, $at + 3) ? 'died' : 'either');
                $ranges[$kind] = self::range($n, $around ? self::AROUND : 0);
            } elseif ($n >= 1 && $n <= self::OLDEST_AGE && self::is($words[$next] ?? '', self::AGO_WORDS)) {
                $ranges[$born ? 'born' : 'died'] = self::range($thisYear - $n, $around ? self::AROUND : self::LOOSE);
            } elseif ($n >= 1 && $n <= self::OLDEST_AGE
                && (self::near($words, self::AGE_BEFORE, $at - 2, $at) || self::is($words[$next] ?? '', self::AGE_AFTER))) {
                $ranges['age'] = self::range($n, $around ? self::AROUND : self::LOOSE);
            }
        }

        $village = self::village($words, $used);
        $said = $village !== null || array_filter($ranges) !== [];
        $vocabulary = [...self::AROUND_WORDS, ...self::DIED_WORDS, ...self::BORN_WORDS, ...self::AGE_BEFORE, ...self::AGE_AFTER,
            ...self::YEAR_WORDS, ...self::AGO_WORDS, ...self::VILLAGE_WORDS, ...self::FILLER];

        $name = [];

        foreach ($words as $at => $word) {
            if (! isset($used[$at]) && ! ctype_digit($word) && ! ($said && self::is($word, $vocabulary))) {
                $name[] = $word;
            }
        }

        return new self($name, $village, $ranges['died'], $ranges['born'], $ranges['either'], $ranges['age']);
    }

    public function isEmpty(): bool
    {
        return $this->name === [] && $this->village === null
            && $this->died === null && $this->born === null && $this->either === null && $this->age === null;
    }

    /**
     * The village named beside a word for "village": after "village" ("village shornoghosh"),
     * before "গ্রামের" or after "on/of" ("on shornoghosh village"). One word.
     *
     * @param  list<string>  $words
     * @param  array<int, true>  $used  marks the words it takes
     */
    private static function village(array $words, array &$used): ?string
    {
        foreach ($words as $at => $word) {
            if (! self::is($word, self::VILLAGE_WORDS)) {
                continue;
            }

            $before = $words[$at - 1] ?? null;
            $after = $words[$at + 1] ?? null;
            $nameAfter = $after !== null && ! ctype_digit($after) && ! self::is($after, [...self::FILLER, ...self::AGE_BEFORE, ...self::DIED_WORDS]);
            $of = self::is($word, self::VILLAGE_OF) || self::is($after ?? '', ['er', 'এর'])
                || self::is($words[$at - 2] ?? '', self::PLACE_BEFORE) || ! $nameAfter;

            $pick = $of && $before !== null && ! ctype_digit($before) && ! self::is($before, self::FILLER) ? $at - 1 : ($nameAfter ? $at + 1 : null);

            if ($pick !== null) {
                $used[$at] = $used[$pick] = true;

                return $words[$pick];
            }
        }

        return null;
    }

    /**
     * Is one of these words between two places (both included)?
     *
     * @param  list<string>  $words
     * @param  list<string>  $set
     */
    private static function near(array $words, array $set, int $from, int $to): bool
    {
        for ($at = max(0, $from); $at <= $to; $at++) {
            if (isset($words[$at]) && self::is($words[$at], $set)) {
                return true;
            }
        }

        return false;
    }

    /** @param  list<string>  $set */
    private static function is(string $word, array $set): bool
    {
        static $plain = [];
        $key = md5(implode('|', $set));
        $plain[$key] ??= array_flip(array_map(SoundKey::plain(...), $set));

        return isset($plain[$key][$word]);
    }

    /** @return array{0: int, 1: int} */
    private static function range(int $year, int $give): array
    {
        return [$year - $give, $year + $give];
    }
}
