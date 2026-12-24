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
        $gender = match ($step) {
            'father', 'brother', 'son', 'husband' => Gender::Male,
            'mother', 'sister', 'daughter', 'wife' => Gender::Female,
            default => null,
        };
        $next = relativeOn($page, ['gender' => $gender]);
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
    ['father.father', 'ঠাকুরদা'], ['mother.father', 'দাদু'], ['father.brother', 'কাকা'], ['father.sister', 'পিসি'], ['mother.sister', 'মাসি'],
    ['mother.sister.son', 'মাসতুতো ভাই'], ['brother.daughter', 'ভাইঝি'], ['mother.brother', 'মামা'],
    // No word of its own in this set: put together, never borrowed from the other.
    ['father.father.father', 'ঠাকুরদার বাবা'],
]);

it('puts one more step together, and says only relative beyond that', function (string $path, string $word) {
    expect(called($path))->toBe($word);
})->with([
    ['father.father.sister', 'দাদার বোন'], ['father.father.brother', 'দাদার ভাই'], ['wife.brother', 'স্ত্রীর ভাই'],
    ['father.mother.father', 'দাদির বাবা'], ['son.son.son', 'নাতির ছেলে'], ['brother.child', 'ভাইয়ের সন্তান'],
    ['father.sibling', 'বাবার ভাই বা বোন'], ['daughter.husband.father', 'জামাইয়ের বাবা'],
    ['father.father.brother.son', 'আত্মীয়'], ['parent.father.brother', 'আত্মীয়'],
]);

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
        ->and(called('father.father.sister'))->toBe("grandfather's sister");
});

it('has every key of the Bangla sets in both, and in English', function () {
    $bn = require lang_path('bn/kinship.php');
    $en = require lang_path('en/kinship.php');
    $extra = ['father.father.father', 'father.father.mother', 'mother.father.father', 'mother.father.mother'];

    expect(array_values(array_diff(array_keys($bn['dada']), array_keys($bn['thakurda']))))->toBe($extra)
        ->and(array_diff(array_keys($bn['thakurda']), array_keys($bn['dada'])))->toBe([])
        ->and(array_diff(array_keys($bn['dada'] + $bn['words']), array_keys($en['words'])))->toBe([]);
});
