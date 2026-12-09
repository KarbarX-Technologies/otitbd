<?php

namespace App\Support\Search;

/**
 * How a word sounds, written in a few Latin letters: the same for a Bangla name and the
 * ways people type it on an English keyboard (Avro style):
 *
 *   করিম, korim, karim   → krim (bare)
 *   স্বর্ণঘোষ, shornoghosh → srngs
 *
 * Letters that sound alike are one letter (দ/ড/ধ/ঢ → d, শ/ষ/স → s, ি/ী → i); "o" and the
 * vowel a Bangla consonant carries unwritten are left out on both sides. A key is only
 * compared with other keys, never shown.
 *
 * Ported from the owner's KarbarX and Guptodhan (SoundKey). OtitBD adds: ব-ফলা is silent
 * (স্বর্ণ, বিশ্বাস) except after ম (আম্বিয়া); "w" and ওয় are silent on both sides (biswas,
 * ওয়াহিদ = wahid); and bare() for names.
 */
final class SoundKey
{
    /** Latin letters written together for one sound; চ is "C" until the single "c" has been read. */
    private const array LATIN_JOINED = [
        'chh' => 'C', 'ch' => 'C', 'kh' => 'k', 'gh' => 'g', 'jh' => 'j', 'th' => 't', 'dh' => 'd',
        'ph' => 'f', 'bh' => 'b', 'sh' => 's', 'ck' => 'k', 'qu' => 'k',
        'ee' => 'i', 'oo' => 'u', 'ou' => 'u',
    ];

    private const array LATIN = [
        'q' => 'k', 'x' => 'ks', 'z' => 'j', 'v' => 'b', 'o' => '', 'w' => '',
    ];

    /**
     * The sound of each Bangla sign. Words arrive through plain(), so ড়, ঢ় and য় are always
     * the letter and its dot. The longest sign is read first (strtr). Signs with no sound of
     * their own (hasanta, chandrabindu, visarga) are not listed and fall away.
     */
    private const array BANGLA = [
        'ক্ষ' => 'k', 'জ্ঞ' => 'g', "\u{0993}\u{09AF}\u{09BC}" => '', "\u{09CD}\u{09AF}" => '',
        'ম্ব' => 'mb', "\u{09CD}\u{09AC}" => '',
        "\u{09A1}\u{09BC}" => 'r', "\u{09A2}\u{09BC}" => 'r', "\u{09AF}\u{09BC}" => 'i',
        'অ' => '', 'আ' => 'a', 'া' => 'a', 'ই' => 'i', 'ঈ' => 'i', 'ি' => 'i', 'ী' => 'i',
        'উ' => 'u', 'ঊ' => 'u', 'ু' => 'u', 'ূ' => 'u', 'ঋ' => 'ri', 'ৃ' => 'ri',
        'এ' => 'e', 'ে' => 'e', 'ঐ' => 'i', 'ৈ' => 'i', 'ও' => '', 'ো' => '', 'ঔ' => 'u', 'ৌ' => 'u',
        'ক' => 'k', 'খ' => 'k', 'গ' => 'g', 'ঘ' => 'g', 'ঙ' => 'ng',
        'চ' => 'c', 'ছ' => 'c', 'জ' => 'j', 'ঝ' => 'j', 'য' => 'j', 'ঞ' => 'n',
        'ট' => 't', 'ঠ' => 't', 'ত' => 't', 'থ' => 't', 'ৎ' => 't',
        'ড' => 'd', 'ঢ' => 'd', 'দ' => 'd', 'ধ' => 'd', 'ণ' => 'n', 'ন' => 'n',
        'প' => 'p', 'ফ' => 'f', 'ব' => 'b', 'ভ' => 'b', 'ম' => 'm',
        'র' => 'r', 'ল' => 'l', 'শ' => 's', 'ষ' => 's', 'স' => 's', 'হ' => 'h',
        'ং' => 'ng',
    ];

    public static function of(string $word): string
    {
        $word = self::plain($word);

        if (preg_match('/[a-z]/', $word) === 1) {
            $word = strtr($word, self::LATIN_JOINED);
            // "c" is "s" before e, i and y, else "k". "y" is "i": য় is typed "y", "i" or not at all.
            $word = preg_replace(['/c(?=[eiy])/', '/c/', '/y/'], ['s', 'k', 'i'], $word) ?? $word;
            $word = strtr(strtr($word, self::LATIN), ['C' => 'c']);
        }

        // A doubled letter is one sound (আম্মা, mohammad).
        $key = preg_replace('/[^a-z]/', '', strtr($word, self::BANGLA)) ?? '';

        return preg_replace('/(.)\1+/', '$1', $key) ?? $key;
    }

    /** The key without "a", which people write as "a", "o" or not at all (karim, korim, করিম). */
    public static function bare(string $word): string
    {
        $key = str_replace('a', '', self::of($word));

        return preg_replace('/(.)\1+/', '$1', $key) ?? $key;
    }

    /** Lower case, Bangla digits as English, and one spelling for ড়, ঢ় and য় (saved two ways). */
    public static function plain(string $text): string
    {
        return strtr(mb_strtolower(trim($text)), [
            "\u{09DC}" => "\u{09A1}\u{09BC}", "\u{09DD}" => "\u{09A2}\u{09BC}", "\u{09DF}" => "\u{09AF}\u{09BC}",
            '০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9',
        ]);
    }

    /**
     * The words of a text, plain: letters and digits only, a number written onto a word
     * ("1950e", "২০বছর") apart from it.
     *
     * @return list<string>
     */
    public static function words(string $text): array
    {
        $spaced = preg_replace(['/(\d)(?=[^\d\s])/u', '/([^\d\s])(?=\d)/u'], '$1 ', self::plain($text)) ?? '';

        return preg_split('/[^\p{L}\p{M}\p{N}]+/u', $spaced, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }
}
