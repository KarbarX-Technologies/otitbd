<?php

use App\Enums\LinkType;
use App\Models\FamilyLink;
use App\Models\Memorial;
use App\Models\MemorialMember;
use App\Models\Person;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(LazilyRefreshDatabase::class)
    ->in('Feature');

/**
 * A family-only page with an owner.
 *
 * @param  array<string, mixed>  $attributes
 */
function familyPage(array $attributes = []): Memorial
{
    return Memorial::factory()->familyOnly()->create($attributes + ['owner_id' => User::factory()->create()->id]);
}

/**
 * Someone who has joined the page's family.
 *
 * @param  array<string, mixed>  $attributes
 */
function memberOf(Memorial $memorial, array $attributes = []): User
{
    $user = User::factory()->create();
    MemorialMember::factory()->for($memorial)->for($user)->create($attributes);

    return $user;
}

/**
 * Someone added to the family tree from this page: passed away and only a name, unless told otherwise.
 *
 * @param  array<string, mixed>  $attributes
 */
function relativeOn(Memorial $memorial, array $attributes = []): Person
{
    return Person::factory()->create($attributes + ['home_memorial_id' => $memorial->id]);
}

/** Store a link as it is, without the rules of LinkPeople. */
function linkUp(LinkType $type, Person $from, Person $to): FamilyLink
{
    return FamilyLink::query()->create([
        'type' => $type, 'from_person_id' => $from->id, 'to_person_id' => $to->id, 'approved_at' => now(),
    ]);
}

/**
 * An invented family of 30 in four generations around a page whose own parents are not known:
 * the eldest couple, their seven children, and the page's person married to a granddaughter.
 *
 * @return array{page: Memorial, people: array<string, Person>}
 */
function thirtyRelatives(Memorial $page): array
{
    $people = ['me' => Person::ofPage($page)];
    $people['me']->update(['gender' => 'male']);
    $add = function (string $key, string $gender, string $name, ?int $born = null, ?int $died = null) use ($page, &$people): Person {
        return $people[$key] = relativeOn($page, ['gender' => $gender, 'name_bn' => $name, 'birth_year' => $born, 'death_year' => $died, 'is_living' => $died === null]);
    };
    $family = function (Person $one, ?Person $two, Person ...$children): void {
        if ($two !== null) {
            linkUp(LinkType::SpouseOf, $one, $two);
        }
        foreach (array_filter([$one, $two]) as $parent) {
            foreach ($children as $child) {
                linkUp(LinkType::ParentOf, $parent, $child);
            }
        }
    };

    [$grandfather, $grandmother] = [$add('grandfather', 'male', 'দাদু এক', 1928, 2010), $add('grandmother', 'female', 'দাদি এক', 1932)];
    $branches = [];
    foreach (['a' => 7, 'b' => 2, 'c' => 4, 'd' => 2, 'e' => 0, 'f' => 0, 'g' => 0] as $key => $children) {
        $branches[] = $head = $add($key, $children === 0 ? 'female' : 'male', "শাখা $key", 1950 + 2 * count($branches));
        $partner = $children === 0 ? null : $add($key.'-wife', 'female', "বধূ $key", 1956, $key === 'c' ? 2019 : null);
        $family($head, $partner, ...array_map(fn (int $i): Person => $add("$key$i", $i % 2 === 0 ? 'male' : 'female', "সন্তান $key$i", 1980 + $i), $children === 0 ? [] : range(1, $children)));
    }
    $family($grandfather, $grandmother, ...$branches);
    $family($people['me'], $people['b1'], $add('son', 'male', 'ছোট খোকা', 2020));

    return ['page' => $page, 'people' => $people];
}
