<?php

use App\Actions\AddRelative;
use App\Enums\Gender;
use App\Enums\LinkType;
use App\Enums\Relation;
use App\Models\FamilyLink;
use App\Models\Memorial;
use App\Models\Person;
use App\Models\User;
use App\Support\FamilyTree;
use Illuminate\Validation\ValidationException;

/** Add someone as the owner of the page. */
function addTo(Memorial $page, Person $to, Relation $relation, Person|string $who = 'নতুন', ?Person $otherParent = null, bool $married = false): Person
{
    $owner = $page->owner ?? User::factory()->create();

    return app(AddRelative::class)->handle(FamilyTree::open($page, $owner), $page, $to->refresh(), $relation,
        is_string($who) ? ['name_bn' => $who, 'is_living' => false] : $who, $owner, $otherParent, $married);
}

/** @return list<string> "parent_of 1 2" for each link, with people numbered as added */
function linksNow(): array
{
    $number = array_flip(Person::query()->orderBy('id')->pluck('id')->all());

    return FamilyLink::query()->orderBy('id')->get()
        ->map(fn (FamilyLink $link) => $link->type->value.' '.$number[$link->from_person_id].' '.$number[$link->to_person_id])->values()->all();
}

it('adds a father, then his father, as far back as the family knows', function () {
    $page = familyPage();
    $root = Person::ofPage($page);

    $father = addTo($page, $root, Relation::Father);
    addTo($page, $father, Relation::Father);

    expect(linksNow())->toBe(['parent_of 1 0', 'parent_of 2 1'])
        ->and($father->gender)->toBe(Gender::Male)
        ->and($father->added_by)->toBe($page->owner_id)
        ->and($father->home_memorial_id)->toBe($page->id);
});

it('makes the second parent the spouse of the first only when the family says so', function (bool $married, array $links) {
    $page = familyPage();
    $root = Person::ofPage($page);
    addTo($page, $root, Relation::Father);

    addTo($page, $root, Relation::Mother, married: $married);

    expect(linksNow())->toBe($links);
})->with([
    [true, ['parent_of 1 0', 'parent_of 2 0', 'spouse_of 1 2']],
    [false, ['parent_of 1 0', 'parent_of 2 0']],
]);

it('gives a child both parents, and a brother the same parents', function () {
    $page = familyPage();
    $root = Person::ofPage($page);
    $root->update(['gender' => Gender::Male]);
    $wife = addTo($page, $root, Relation::Spouse);

    $son = addTo($page, $root, Relation::Son, otherParent: $wife);
    addTo($page, $son, Relation::Sister);

    expect($wife->gender)->toBe(Gender::Female)
        ->and(linksNow())->toBe(['spouse_of 0 1', 'parent_of 0 2', 'parent_of 1 2', 'parent_of 0 3', 'parent_of 1 3']);
});

it('adds nobody when a rule says no', function (Relation $relation, string $why, Closure $before) {
    $page = familyPage();
    $root = Person::ofPage($page);
    $before($page, $root);
    [$people, $links] = [Person::query()->count(), FamilyLink::query()->count()];

    expect(fn () => addTo($page, $root, $relation))->toThrow(ValidationException::class, __('tree.errors.'.$why))
        ->and(Person::query()->count())->toBe($people)
        ->and(FamilyLink::query()->count())->toBe($links);
})->with([
    'a second father' => [Relation::Father, 'has_father', fn (Memorial $page, Person $root) => addTo($page, $root, Relation::Father)],
    'a second mother' => [Relation::Mother, 'has_mother', fn (Memorial $page, Person $root) => addTo($page, $root, Relation::Mother)],
    'a brother with no parent known' => [Relation::Brother, 'parent_first', fn () => null],
    'a third parent' => [Relation::Father, 'two_parents', function (Memorial $page, Person $root) {
        linkUp(LinkType::ParentOf, relativeOn($page, ['gender' => null]), $root);
        linkUp(LinkType::ParentOf, relativeOn($page, ['gender' => null]), $root);
    }],
    'more than 500 people' => [Relation::Son, 'full', fn (Memorial $page) => Person::factory()->count(499)->create(['home_memorial_id' => $page->id])],
]);

it('joins the person of another page the same owner looks after, without a new name', function () {
    $page = familyPage();
    $root = Person::ofPage($page);
    $other = Person::ofPage(familyPage(['owner_id' => $page->owner_id]));

    addTo($page, $root, Relation::Mother, $other);

    expect(Person::query()->count())->toBe(2)
        ->and($other->refresh()->gender)->toBe(Gender::Female)
        ->and(linksNow())->toBe(['parent_of 1 0']);
});

it('does not take a man\'s page for a mother', function () {
    $page = familyPage();
    $root = Person::ofPage($page);
    $man = Person::ofPage(familyPage(['owner_id' => $page->owner_id]));
    $man->update(['gender' => Gender::Male]);

    expect(fn () => addTo($page, $root, Relation::Mother, $man))->toThrow(ValidationException::class, __('tree.errors.other_word'))
        ->and(FamilyLink::query()->count())->toBe(0);
});
