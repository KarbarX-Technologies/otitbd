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

use function Pest\Laravel\actingAs;

beforeEach(fn () => config()->set('features.family_tree', true));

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

/**
 * A person with both parents, and another wife of the father.
 *
 * @return array{0: Memorial, 1: Person, 2: Person, 3: Person, 4: Person} page, person, father, mother, other wife
 */
function twoWives(): array
{
    $page = familyPage();
    $root = Person::ofPage($page);
    $father = addTo($page, $root, Relation::Father, 'রহিম');
    $mother = addTo($page, $root, Relation::Mother, 'সালমা', married: true);
    $other = addTo($page, $father, Relation::Wife, 'হাসিনা');

    return [$page, $root, $father, $mother, $other];
}

/** @return list<int> the parents of the last person added */
function parentsOfNewest(): array
{
    return FamilyLink::query()->where('type', LinkType::ParentOf)
        ->where('to_person_id', Person::query()->max('id'))->orderBy('from_person_id')->pluck('from_person_id')->all();
}

it('gives a brother or sister the parents the family chose, the same ones when nothing is said', function (Closure $chosen, array $expected) {
    [$page, $root, $father, $mother, $other] = $family = twoWives();
    $parents = $chosen(...$family);

    actingAs($page->owner)->post(route('memorials.family.store', $page), [
        'to' => $root->slug, 'relation' => 'sister', 'name_bn' => 'নতুন', 'living' => 'no', ...($parents === null ? [] : ['parents' => $parents]),
    ])->assertSessionHasNoErrors()->assertRedirect();

    expect(Person::query()->count())->toBe(5)
        ->and(parentsOfNewest())->toBe(array_map(fn (int $i): int => $family[$i]->id, $expected));
})->with([
    'nothing said' => [fn () => null, [2, 3]],
    'the same two' => [fn ($page, $root, $father, $mother) => "$father->slug,$mother->slug", [2, 3]],
    'the other wife' => [fn ($page, $root, $father, $mother, $other) => "$father->slug,$other->slug", [2, 4]],
    'only the father' => [fn ($page, $root, $father) => $father->slug, [2]],
    'only the mother' => [fn ($page, $root, $father, $mother) => $mother->slug, [3]],
]);

it('adds nobody when the chosen parents are not on the list', function (Closure $chosen) {
    [$page, $root] = $family = twoWives();
    $parents = $chosen(...$family);
    $people = Person::query()->count();

    actingAs($page->owner)->post(route('memorials.family.store', $page), [
        'to' => $root->slug, 'relation' => 'brother', 'name_bn' => 'নতুন', 'living' => 'no', 'parents' => $parents,
    ])->assertSessionHasErrors('parents');

    expect(Person::query()->count())->toBe($people);
})->with([
    'two wives' => [fn ($page, $root, $father, $mother, $other) => "$mother->slug,$other->slug"],
    'someone of another family' => [fn ($page, $root, $father) => $father->slug.','.Person::ofPage(familyPage())->slug],
    'a list' => [fn ($page, $root, $father) => [$father->slug]],
]);

it('does not look at the chosen parents for any other relation', function () {
    [$page, $root, $father] = twoWives();

    actingAs($page->owner)->post(route('memorials.family.store', $page), [
        'to' => $root->slug, 'relation' => 'son', 'name_bn' => 'নতুন', 'living' => 'no', 'parents' => $father->slug,
    ])->assertSessionHasNoErrors();

    expect(parentsOfNewest())->toBe([$root->id]);
});

it('keeps the question about parents closed, and leaves it out when there is one answer', function () {
    [$page, $root, $father] = twoWives();
    $form = fn (Person $to) => actingAs($page->owner)->get(route('memorials.family.add', [$page, 'to' => $to->slug, 'as' => 'brother']))->assertOk();

    $form($root)->assertSee(__('tree.parents_differ'))
        ->assertSeeInOrder(['রহিম ও সালমা', 'রহিম ও হাসিনা', 'রহিম, মা জানা নেই', 'সালমা, বাবা জানা নেই'])
        ->assertDontSee(' open>', false);
    $form($father)->assertDontSee(__('tree.parents_differ'));
    addTo($page, $father, Relation::Father);
    $form($father)->assertDontSee(__('tree.parents_differ'));
});
