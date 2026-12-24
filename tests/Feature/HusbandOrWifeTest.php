<?php

use App\Enums\Gender;
use App\Enums\LinkType;
use App\Models\Memorial;
use App\Models\Person;
use App\Models\User;
use App\Support\FamilyTree;

use function Pest\Laravel\actingAs;

beforeEach(fn () => config()->set('features.family_tree', true));

/** @return array{0: Memorial, 1: User, 2: Person} a page, its owner and its person, of whom it is not known whether a man or a woman */
function unknownPerson(): array
{
    $page = familyPage();

    return [$page, $page->owner ?? throw new RuntimeException('no owner'), Person::ofPage($page)];
}

it('asks which of the two when it is not known, and only offers the right one when it is', function () {
    [$page, $owner, $root] = unknownPerson();
    $form = route('memorials.family.add', [$page, 'as' => 'spouse']);

    actingAs($owner)->get($form)->assertOk()->assertSee('id="is-wife"', false)->assertSee('id="is-husband"', false)
        ->assertDontSee('স্বামী বা স্ত্রী');

    $root->update(['gender' => Gender::Male]);
    actingAs($owner)->get($form)->assertOk()->assertSee('id="is-wife"', false)->assertDontSee('id="is-husband"', false)
        ->assertSeeHtmlInOrder(['value="wife"', 'checked']);
});

it('learns about both from the one answer, and says it on every page', function (string $answer, Gender $new, Gender $own, string $word) {
    [$page, $owner, $root] = unknownPerson();

    actingAs($owner)->post(route('memorials.family.store', $page), ['to' => $root->slug, 'relation' => $answer, 'name_bn' => 'সঙ্গী', 'living' => 'no'])
        ->assertSessionHasNoErrors()->assertRedirect();

    $partner = Person::query()->where('name_bn', 'সঙ্গী')->sole();
    expect($partner->gender)->toBe($new)->and($root->refresh()->gender)->toBe($own)
        ->and(FamilyTree::open($page, $owner)->labels($root)[$partner->id])->toBe($word);
    foreach (['memorials.family', 'memorials.family.tree', 'memorials.family.both', 'memorials.family.children', 'memorials.show'] as $name) {
        actingAs($owner)->get(route($name, $page))->assertOk()->assertDontSee('স্বামী বা স্ত্রী');
    }
})->with([
    ['wife', Gender::Female, Gender::Male, 'স্ত্রী'],
    ['husband', Gender::Male, Gender::Female, 'স্বামী'],
]);

it('does not take a husband for a man', function () {
    [$page, $owner, $root] = unknownPerson();
    $root->update(['gender' => Gender::Male]);

    actingAs($owner)->post(route('memorials.family.store', $page), ['to' => $root->slug, 'relation' => 'husband', 'name_bn' => 'সঙ্গী', 'living' => 'no'])
        ->assertSessionHasErrors('relation');

    expect(Person::query()->where('name_bn', 'সঙ্গী')->exists())->toBeFalse();
});

it('keeps a couple one of each when the family answers for one or corrects it', function (?Gender $before, Gender $after) {
    [$page, $owner, $root] = unknownPerson();
    $partner = relativeOn($page, ['gender' => $before]);
    linkUp(LinkType::SpouseOf, $root, $partner);

    actingAs($owner)->put(route('people.update', $root), ['gender' => 'male'])->assertSessionHasNoErrors();

    expect($root->refresh()->gender)->toBe(Gender::Male)->and($partner->refresh()->gender)->toBe($after);
})->with([
    'empty' => [null, Gender::Female],
    'wrong' => [Gender::Male, Gender::Female],
    'right' => [Gender::Female, Gender::Female],
]);

it('changes no answer in the tree of another page', function () {
    [$page, $owner, $root] = unknownPerson();
    $other = relativeOn(familyPage(), ['gender' => Gender::Male]);
    linkUp(LinkType::SpouseOf, $root, $other);

    actingAs($owner)->put(route('people.update', $root), ['gender' => 'male'])->assertSessionHasNoErrors();

    expect($other->refresh()->gender)->toBe(Gender::Male);
});

it('asks in the words of the family, and only when no word has said it', function () {
    [$page, $owner, $root] = unknownPerson();
    $wife = relativeOn($page, ['gender' => null]);
    linkUp(LinkType::SpouseOf, $root, $wife);
    $form = fn () => actingAs($owner)->get(route('people.edit', $wife))->assertOk()->assertDontSee('পুরুষ')->assertDontSee('নারী');

    $form()->assertSeeInOrder(['স্বামী', 'স্ত্রী'])->assertDontSee(__('tree.wrong_word'));
    $wife->update(['gender' => Gender::Female]);
    $form()->assertSee(__('tree.wrong_word'));
});

it('keeps what is known when the form does not say it', function () {
    [$page, $owner] = unknownPerson();
    $sister = relativeOn($page, ['gender' => Gender::Female]);

    actingAs($owner)->put(route('people.update', $sister), ['name_bn' => 'নতুন নাম', 'living' => 'no'])->assertSessionHasNoErrors();

    expect($sister->refresh()->only('name_bn', 'gender'))->toBe(['name_bn' => 'নতুন নাম', 'gender' => Gender::Female]);
});

it('asks for the wife of a man on the page of his children', function () {
    [$page, $owner, $root] = unknownPerson();
    $root->update(['gender' => Gender::Male]);

    actingAs($owner)->get(route('memorials.family.children', $page))->assertOk()->assertSee('স্ত্রী যোগ করুন')->assertDontSee('স্বামী');
});

it('fills in couples already in the tree, only where one is known and the other is empty', function () {
    $page = familyPage();
    $couple = function (?Gender $one, ?Gender $two) use ($page): array {
        $both = [relativeOn($page, ['gender' => $one]), relativeOn($page, ['gender' => $two])];
        linkUp(LinkType::SpouseOf, ...$both);

        return $both;
    };
    $couples = [$couple(Gender::Male, null), $couple(null, Gender::Male), $couple(null, null), $couple(Gender::Female, Gender::Female)];
    $single = relativeOn($page, ['gender' => null]);
    $between = relativeOn($page, ['gender' => null]);
    linkUp(LinkType::SpouseOf, $between, relativeOn($page, ['gender' => Gender::Male]));
    linkUp(LinkType::SpouseOf, $between, relativeOn($page, ['gender' => Gender::Female]));

    (require database_path('migrations/2026_12_25_120000_fill_gender_of_known_couples.php'))->up();

    expect(array_map(fn (array $both): array => array_map(fn (Person $person): ?string => $person->refresh()->gender?->value, $both), $couples))
        ->toBe([['male', 'female'], ['female', 'male'], [null, null], ['female', 'female']])
        ->and($single->refresh()->gender)->toBeNull()->and($between->refresh()->gender)->toBeNull();
});
