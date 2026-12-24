<?php

use App\Actions\OrderChildren;
use App\Enums\Gender;
use App\Enums\KinWords;
use App\Enums\LinkType;
use App\Models\FamilyLink;
use App\Models\Memorial;
use App\Models\Person;
use App\Support\FamilyTree;
use App\Support\Kinship;
use Illuminate\Validation\ValidationException;

/**
 * Sons of one parent, named as given.
 *
 * @param  array<string, array<string, mixed>>  $sons
 * @return array<string, Person>
 */
function sonsOf(Memorial $page, Person $parent, array $sons): array
{
    $made = [];
    foreach ($sons as $name => $facts) {
        $made[$name] = relativeOn($page, ['name_bn' => $name, 'gender' => Gender::Male, ...$facts]);
        linkUp(LinkType::ParentOf, $parent, $made[$name]);
    }

    return $made;
}

/** @return list<string> */
function childrenNow(Memorial $page, Person $parent): array
{
    return array_values(FamilyTree::open($page, null)->childrenOf($parent)->pluck('name_bn')->all());
}

it('keeps the order the family gives, without any birth year', function () {
    $page = Memorial::factory()->create();
    $root = Person::ofPage($page);
    ['ক' => $a, 'খ' => $b, 'গ' => $c] = sonsOf($page, $root, ['ক' => [], 'খ' => [], 'গ' => []]);

    app(OrderChildren::class)->handle($root, [$c->id, $a->id, $b->id]);

    $tree = FamilyTree::open($page, null);
    expect(childrenNow($page, $root))->toBe(['গ', 'ক', 'খ'])
        ->and($tree->siblingsOf($a)->pluck('name_bn')->all())->toBe(['গ', 'খ'])
        ->and($tree->isElder($c, $a))->toBeTrue()
        ->and($tree->isElder($b, $a))->toBeFalse();
});

it('tells জেঠা from কাকা by that order, and neither once it is forgotten', function () {
    $page = Memorial::factory()->create();
    $me = Person::ofPage($page);
    $grandfather = relativeOn($page, ['gender' => Gender::Male]);
    ['বড়' => $elder, 'বাবা' => $father, 'ছোট' => $younger] = sonsOf($page, $grandfather, ['বড়' => [], 'বাবা' => [], 'ছোট' => []]);
    linkUp(LinkType::ParentOf, $father, $me);
    $words = function () use ($page, $me, $elder, $younger): array {
        $kin = new Kinship(FamilyTree::open($page, null), $me, KinWords::Thakurda);

        return [$kin->name($elder), $kin->name($younger)];
    };

    app(OrderChildren::class)->handle($grandfather, [$elder->id, $father->id, $younger->id]);
    expect($words())->toBe(['জেঠা', 'কাকা']);

    app(OrderChildren::class)->handle($grandfather, []);
    expect($words())->toBe(['বাবার ভাই', 'বাবার ভাই']);
});

it('refuses an order that exact birth years contradict, and changes nothing', function () {
    $page = Memorial::factory()->create();
    $root = Person::ofPage($page);
    ['ক' => $a, 'খ' => $b, 'গ' => $c] = sonsOf($page, $root, ['ক' => ['birth_year' => 1950], 'খ' => [], 'গ' => ['birth_year' => 1960]]);

    expect(fn () => app(OrderChildren::class)->handle($root, [$c->id, $b->id, $a->id]))
        ->toThrow(ValidationException::class, __('tree.errors.order_years'))
        ->and(FamilyLink::query()->whereNotNull('position')->count())->toBe(0);
});

it('lets the family order twins and "about" years', function (array $first, array $second) {
    $page = Memorial::factory()->create();
    $root = Person::ofPage($page);
    ['ক' => $a, 'খ' => $b] = sonsOf($page, $root, ['ক' => $first, 'খ' => $second]);

    app(OrderChildren::class)->handle($root, [$b->id, $a->id]);

    expect(childrenNow($page, $root))->toBe(['খ', 'ক']);
})->with([
    'twins' => [['birth_year' => 1950], ['birth_year' => 1950]],
    'about' => [['birth_year' => 1950], ['birth_year' => 1960, 'birth_about' => true]],
]);

it('puts a child added later among the others by birth year, else last', function () {
    $page = Memorial::factory()->create();
    $root = Person::ofPage($page);
    ['ক' => $a, 'খ' => $b] = sonsOf($page, $root, ['ক' => ['birth_year' => 1950], 'খ' => ['birth_year' => 1960]]);
    app(OrderChildren::class)->handle($root, [$a->id, $b->id]);
    sonsOf($page, $root, ['গ' => [], 'ঘ' => ['birth_year' => 1955]]);

    expect(childrenNow($page, $root))->toBe(['ক', 'ঘ', 'খ', 'গ']);
});

it('gives the other parent the same order, but not one with more children', function () {
    $page = Memorial::factory()->create();
    $father = Person::ofPage($page);
    $first = relativeOn($page, ['gender' => Gender::Female]);
    $second = relativeOn($page, ['gender' => Gender::Female]);
    ['ক' => $a, 'খ' => $b, 'গ' => $c] = sonsOf($page, $father, ['ক' => [], 'খ' => [], 'গ' => []]);
    linkUp(LinkType::ParentOf, $first, $a);
    linkUp(LinkType::ParentOf, $first, $b);
    linkUp(LinkType::ParentOf, $second, $c);
    ['ঘ' => $d] = sonsOf($page, $second, ['ঘ' => []]);

    app(OrderChildren::class)->handle($father, [$c->id, $b->id, $a->id]);

    $tree = FamilyTree::open($page, null);
    expect(childrenNow($page, $first))->toBe(['খ', 'ক'])
        // Half-siblings by the father: known. By the mother: never asked, so never said.
        ->and($tree->isElder($c, $a))->toBeTrue()
        ->and($tree->isElder($c, $d))->toBeNull();
});

it('takes only children of that parent', function () {
    $page = Memorial::factory()->create();
    $root = Person::ofPage($page);
    ['ক' => $a] = sonsOf($page, $root, ['ক' => []]);

    app(OrderChildren::class)->handle($root, [relativeOn($page)->id, $a->id]);

    expect(FamilyLink::query()->whereNotNull('position')->pluck('to_person_id')->all())->toBe([$a->id]);
});
