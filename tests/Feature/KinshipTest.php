<?php

use App\Enums\Gender;
use App\Enums\KinWords;
use App\Enums\LinkType;
use App\Models\Memorial;
use App\Models\Person;
use App\Support\FamilyTree;
use App\Support\Kinship;

/**
 * Build a path from "me" one step at a time ("father.brother.son") and say what the last one is called.
 */
function called(string $path, KinWords $set = KinWords::Dada): ?string
{
    $page = Memorial::factory()->create();
    $me = Person::ofPage($page);
    $at = $me;
    foreach (explode('.', $path) as $step) {
        // "elder-brother" is a brother born two years before the one he is a brother of.
        $age = match (true) {
            str_starts_with($step, 'elder-') => -2, str_starts_with($step, 'younger-') => 2, default => null,
        };
        $step = (string) preg_replace('/^(elder|younger)-/', '', $step);
        $gender = match ($step) {
            'father', 'brother', 'son', 'husband' => Gender::Male,
            'mother', 'sister', 'daughter', 'wife' => Gender::Female,
            default => null,
        };
        if ($age !== null && $at->bornIn()[0] === null) {
            $at->update(['birth_year' => 1920]);
        }
        $next = relativeOn($page, ['gender' => $gender, 'birth_year' => $age === null ? null : $at->bornIn()[0] + $age]);
        if (in_array($step, ['father', 'mother', 'parent'], true)) {
            linkUp(LinkType::ParentOf, $next, $at);
        } elseif (in_array($step, ['son', 'daughter', 'child'], true)) {
            linkUp(LinkType::ParentOf, $at, $next);
        } elseif (in_array($step, ['husband', 'wife', 'spouse'], true)) {
            linkUp(LinkType::SpouseOf, $at, $next);
        } else {
            $parent = relativeOn($page, ['gender' => null]);
            linkUp(LinkType::ParentOf, $parent, $at);
            linkUp(LinkType::ParentOf, $parent, $next);
        }
        $at = $next;
    }

    return (new Kinship(FamilyTree::open($page, null), $me, $set))->name($at);
}

it('has a word for every relation of the first set', function (string $path, string $word) {
    expect(called($path))->toBe($word);
})->with([
    ['father', 'বাবা'], ['mother', 'মা'], ['parent', 'বাবা বা মা'], ['sibling', 'ভাই বা বোন'], ['child', 'সন্তান'], ['spouse', 'স্বামী বা স্ত্রী'],
    ['father.father', 'দাদা'], ['father.mother', 'দাদি'], ['mother.father', 'নানা'], ['mother.mother', 'নানি'],
    ['father.father.father', 'পরদাদা'], ['mother.father.mother', 'পরনানি'],
    ['son.daughter', 'নাতনি'], ['brother', 'ভাই'], ['sister', 'বোন'],
    ['father.brother', 'চাচা'], ['father.sister', 'ফুফু'], ['mother.brother', 'মামা'], ['mother.sister', 'খালা'],
    ['father.brother.wife', 'চাচি'], ['father.sister.husband', 'ফুফা'], ['mother.brother.wife', 'মামি'], ['mother.sister.husband', 'খালু'],
    ['father.sister.daughter', 'ফুফাতো বোন'], ['mother.brother.son', 'মামাতো ভাই'],
    ['brother.son', 'ভাতিজা'], ['sister.daughter', 'ভাগ্নি'],
    ['wife.father', 'শ্বশুর'], ['husband.mother', 'শাশুড়ি'], ['son.wife', 'পুত্রবধূ'], ['daughter.husband', 'জামাই'],
]);

it('has the words of the second set', function (string $path, string $word) {
    expect(called($path, KinWords::Thakurda))->toBe($word);
})->with([
    ['father.father', 'ঠাকুরদা'], ['mother.father', 'দাদু'], ['father.sister', 'পিসি'], ['mother.sister', 'মাসি'],
    ['mother.sister.son', 'মাসতুতো ভাই'], ['brother.daughter', 'ভাইঝি'], ['mother.brother', 'মামা'],
    // No word of its own in this set: put together, never borrowed from the other.
    ['father.father.father', 'ঠাকুরদার বাবা'],
]);

it('tells an elder one from a younger one when both years are known, and says it plainly when not', function (string $path, string $dada, string $thakurda) {
    expect(called($path))->toBe($dada)
        ->and(called($path, KinWords::Thakurda))->toBe($thakurda);
})->with([
    ['father.elder-brother', 'চাচা', 'জেঠা'], ['father.younger-brother', 'চাচা', 'কাকা'], ['father.brother', 'চাচা', 'বাবার ভাই'],
    ['father.elder-brother.wife', 'চাচি', 'জেঠিমা'], ['father.younger-brother.wife', 'চাচি', 'কাকিমা'], ['father.brother.wife', 'চাচি', 'বাবার ভাইয়ের স্ত্রী'],
    ['father.elder-brother.son', 'চাচাতো ভাই', 'জেঠতুতো ভাই'], ['father.younger-brother.daughter', 'চাচাতো বোন', 'কাকাতো বোন'], ['father.brother.son', 'চাচাতো ভাই', 'বাবার ভাইয়ের ছেলে'],
    ['elder-brother.wife', 'ভাবি', 'বউদি'], ['younger-brother.wife', 'ভাইয়ের স্ত্রী', 'ভাইয়ের স্ত্রী'], ['brother.wife', 'ভাইয়ের স্ত্রী', 'ভাইয়ের স্ত্রী'],
    ['elder-sister.husband', 'দুলাভাই', 'জামাইবাবু'], ['younger-sister.husband', 'বোনের স্বামী', 'বোনের স্বামী'], ['sister.husband', 'বোনের স্বামী', 'বোনের স্বামী'],
    // Where age changes nothing, the word stays.
    ['elder-brother', 'ভাই', 'ভাই'], ['elder-brother.son', 'ভাতিজা', 'ভাইপো'], ['father.elder-sister', 'ফুফু', 'পিসি'], ['father.father.elder-brother', 'দাদার ভাই', 'ঠাকুরদার ভাই'],
]);

it('does not call anyone elder by the same year or an "about" year', function (int $year, bool $about) {
    $page = Memorial::factory()->create();
    $me = Person::ofPage($page);
    $parent = relativeOn($page);
    $brother = relativeOn($page, ['gender' => Gender::Male, 'birth_year' => $year, 'birth_about' => $about]);
    $wife = relativeOn($page, ['gender' => Gender::Female]);
    linkUp(LinkType::ParentOf, $parent, $me);
    linkUp(LinkType::ParentOf, $parent, $brother);
    linkUp(LinkType::SpouseOf, $brother, $wife);

    expect((new Kinship(FamilyTree::open($page, null), $me))->name($wife))->toBe('ভাইয়ের স্ত্রী');
})->with(['twins' => [1948, false], 'about' => [1930, true]]);

it('puts any further steps together, one by one', function (string $path, string $word) {
    expect(called($path))->toBe($word);
})->with([
    ['father.father.sister', 'দাদার বোন'], ['father.father.brother', 'দাদার ভাই'], ['wife.brother', 'স্ত্রীর ভাই'],
    ['father.mother.father', 'দাদির বাবা'], ['son.son.son', 'নাতির ছেলে'], ['brother.child', 'ভাইয়ের সন্তান'],
    ['father.sibling', 'বাবার ভাই বা বোন'], ['daughter.husband.father', 'জামাইয়ের বাবা'],
    // In-laws and their families, as far as the links go.
    ['wife.father.brother', 'শ্বশুরের ভাই'], ['wife.father.brother.wife', 'শ্বশুরের ভাইয়ের স্ত্রী'],
    ['husband.father.sister', 'শ্বশুরের বোন'], ['wife.father.father', 'শ্বশুরের বাবা'],
    ['father.father.brother.son', 'দাদার ভাইয়ের ছেলে'], ['parent.father.brother', 'বাবা বা মার বাবার ভাই'],
    ['father.sister.son.wife', 'ফুফাতো ভাইয়ের স্ত্রী'], ['father.father.brother.son.son.wife', 'দাদার ভাইয়ের ছেলের ছেলের স্ত্রী'],
]);

it('names the cousins of a husband or wife through them', function (string $path, string $word) {
    expect(called($path))->toBe($word);
})->with([
    ['wife.father.brother.son', 'স্ত্রীর চাচাতো ভাই'], ['wife.father.brother.daughter', 'স্ত্রীর চাচাতো বোন'],
    ['wife.mother.sister.daughter', 'স্ত্রীর খালাতো বোন'], ['husband.mother.brother.son', 'স্বামীর মামাতো ভাই'],
    ['wife.father.sister.child', 'স্ত্রীর ফুফাতো ভাই বা বোন'], ['spouse.father.brother.son', 'স্বামী বা স্ত্রীর চাচাতো ভাই'],
    ['wife.father.brother.son.wife', 'স্ত্রীর চাচাতো ভাইয়ের স্ত্রী'], ['wife.father.brother.son.daughter', 'স্ত্রীর চাচাতো ভাইয়ের মেয়ে'],
]);

it('names them in the second set only when it has a word for them', function (string $path, string $word) {
    expect(called($path, KinWords::Thakurda))->toBe($word);
})->with([
    ['wife.father.elder-brother.son', 'স্ত্রীর জেঠতুতো ভাই'], ['wife.father.younger-brother.daughter', 'স্ত্রীর কাকাতো বোন'],
    ['wife.father.brother.son', 'শ্বশুরের ভাইয়ের ছেলে'], ['husband.mother.sister.son', 'স্বামীর মাসতুতো ভাই'],
]);

it('says only relative when no link leads there', function () {
    $page = Memorial::factory()->create();
    $me = Person::ofPage($page);

    expect((new Kinship(FamilyTree::open($page, null), $me))->name(relativeOn($page)))->toBe('আত্মীয়');
});

it('takes the nearest relation when there are two', function () {
    // Cousins who married: she is his wife first, then his uncle's daughter.
    $page = Memorial::factory()->create();
    $me = Person::ofPage($page);
    [$grandfather, $father, $uncle] = [relativeOn($page), relativeOn($page), relativeOn($page)];
    $wife = relativeOn($page, ['gender' => Gender::Female]);
    linkUp(LinkType::ParentOf, $grandfather, $father);
    linkUp(LinkType::ParentOf, $grandfather, $uncle);
    linkUp(LinkType::ParentOf, $father, $me);
    linkUp(LinkType::ParentOf, $uncle, $wife);
    linkUp(LinkType::SpouseOf, $me, $wife);

    $kin = new Kinship(FamilyTree::open($page, null), $me);
    expect($kin->name($wife))->toBe('স্ত্রী')
        ->and($kin->name($uncle))->toBe('চাচা')
        ->and($kin->name($me))->toBeNull();
});

it('speaks English, with one set of words', function () {
    app()->setLocale('en');

    expect(called('father.sister.son', KinWords::Thakurda))->toBe('cousin')
        ->and(called('father.elder-brother', KinWords::Thakurda))->toBe('uncle')
        ->and(called('elder-brother.wife'))->toBe('sister-in-law')
        ->and(called('father.father.sister'))->toBe("grandfather's sister")
        ->and(called('wife.father.brother.daughter'))->toBe("wife's cousin");
});

it('has every key of the Bangla sets in both, and in English', function () {
    $bn = require lang_path('bn/kinship.php');
    $en = require lang_path('en/kinship.php');
    $plain = fn (array $words): array => array_values(array_unique((array) preg_replace('/(elder|younger)-/', '', array_keys($words))));
    $extra = ['father.father.father', 'father.father.mother', 'mother.father.father', 'mother.father.mother'];

    expect(array_values(array_diff($plain($bn['dada']), $plain($bn['thakurda']))))->toBe($extra)
        ->and(array_diff($plain($bn['thakurda']), $plain($bn['dada'])))->toBe([])
        ->and(array_diff($plain($bn['dada'] + $bn['words']), array_keys($en['words'])))->toBe([]);
});
