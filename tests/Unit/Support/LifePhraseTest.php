<?php

use App\Support\Search\LifePhrase;

/*
 * Vague memories typed in the search box, in Bangla, English or Banglish. "Around" (প্রায়,
 * দিকে, আনুমানিক) widens a year or an age by 5. The current year is fixed at 2026.
 */

function phrase(string $text): LifePhrase
{
    return LifePhrase::read($text, 2026);
}

it('reads a death year', function (string $text, array $died) {
    expect(phrase($text)->died)->toBe($died)
        ->and(phrase($text)->name)->toBe(['karim']);
})->with([
    ['karim died around 1950', [1945, 1955]],
    ['karim died in 1950', [1950, 1950]],
    ['karim 1950 sale mara gesen', [1950, 1950]],
    ['karim mara jan 1950 er dike', [1945, 1955]],
]);

it('reads Bangla and counts years back from now', function () {
    $p = phrase('করিম প্রায় ২০ বছর আগে মারা গেছেন');

    expect($p->name)->toBe(['করিম'])
        ->and($p->died)->toBe([2001, 2011]);

    expect(phrase('karim died 20 years ago')->died)->toBe([2005, 2007])
        ->and(phrase('karim 20 bochor age mara gese')->died)->toBe([2005, 2007]);
});

it('reads a birth year and an age', function () {
    expect(phrase('rahima born 1930')->born)->toBe([1930, 1930])
        ->and(phrase('১৯৩০ সালে জন্ম রহিমা')->born)->toBe([1930, 1930])
        ->and(phrase('age around 50')->age)->toBe([45, 55])
        ->and(phrase('৫০ বছর বয়সে মারা যান')->age)->toBe([49, 51])
        ->and(phrase('karim aged 70')->age)->toBe([69, 71]);
});

it('reads a village', function (string $text, string $village, array $name) {
    $p = phrase($text);

    expect($p->village)->toBe($village)
        ->and($p->name)->toBe($name);
})->with([
    ['age around 50 on shornoghosh village', 'shornoghosh', []],
    ['karim from shornoghosh gram', 'shornoghosh', ['karim']],
    ['স্বর্ণঘোষ গ্রামের রহিমা', 'স্বর্ণঘোষ', ['রহিমা']],
    ['karim village shornoghosh', 'shornoghosh', ['karim']],
]);

it('treats a bare year as either birth or death', function () {
    $p = phrase('karim 1950');

    expect($p->either)->toBe([1950, 1950])
        ->and($p->died)->toBeNull()
        ->and($p->born)->toBeNull();
});

it('leaves a plain name alone, filler words included', function () {
    $p = phrase('abu in mia');

    expect($p->name)->toBe(['abu', 'in', 'mia'])
        ->and($p->isEmpty())->toBeFalse()
        ->and($p->died)->toBeNull();
});

it('ignores numbers that are not years or ages', function () {
    expect(phrase('karim 3000')->either)->toBeNull()
        ->and(phrase('karim 1700')->either)->toBeNull();
});
