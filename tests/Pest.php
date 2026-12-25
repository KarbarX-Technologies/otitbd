<?php

use App\Actions\JoinTrees;
use App\Enums\LinkType;
use App\Models\FamilyLink;
use App\Models\Memorial;
use App\Models\MemorialMember;
use App\Models\Person;
use App\Models\PersonMergeRequest;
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

/**
 * A family-only page: grandfather, his son the father, the page's own person, and that person's
 * child, who passed away and is only a name. The uncle is living and has an account.
 *
 * @return array{page: Memorial, grandfather: Person, father: Person, root: Person, child: Person, uncle: Person, user: User}
 */
function findable(string $name, ?string $since = null): array
{
    $page = familyPage(['name_bn' => "পাতা $name"]);
    $user = memberOf($page);
    $user->forceFill(['findable_at' => $since])->save();
    $root = Person::ofPage($page);
    $grandfather = relativeOn($page, ['name_bn' => "দাদা $name", 'gender' => 'male']);
    $father = relativeOn($page, ['name_bn' => "বাবা $name", 'gender' => 'male']);
    $child = relativeOn($page, ['name_bn' => "সন্তান $name", 'gender' => 'male']);
    $uncle = relativeOn($page, ['name_bn' => "চাচা $name", 'gender' => 'male', 'is_living' => true, 'birth_year' => 1960, 'user_id' => $user->id]);
    linkUp(LinkType::ParentOf, $grandfather, $father);
    linkUp(LinkType::ParentOf, $grandfather, $uncle);
    linkUp(LinkType::ParentOf, $father, $root);
    linkUp(LinkType::ParentOf, $root, $child);

    return compact('page', 'grandfather', 'father', 'root', 'child', 'uncle', 'user');
}

/** The two owners join two entries of one person. */
function joinAs(Person $one, Person $two): PersonMergeRequest
{
    $join = app(JoinTrees::class);
    $join->ask($one, $one->home->owner);
    $request = PersonMergeRequest::query()->latest('id')->firstOrFail();
    $join->choose($request, $two, $two->home->owner, []);
    $join->decide($request->refresh(), $one->home->owner, true);

    return $request->refresh();
}

/**
 * Two families, joined in the grandfather.
 *
 * @return array{array{page: Memorial, grandfather: Person, father: Person, root: Person, child: Person, uncle: Person, user: User}, array{page: Memorial, grandfather: Person, father: Person, root: Person, child: Person, uncle: Person, user: User}, PersonMergeRequest}
 */
function joinedPair(?string $since = null): array
{
    $one = findable('ক');
    $two = findable('খ', $since);

    return [$one, $two, joinAs($one['grandfather'], $two['grandfather'])];
}

/** What a page says, to compare two answers: without what was typed, tokens, and the head, where some parts come only once in a test run. */
function mainOf(string $html): string
{
    expect(preg_match('#<main.*</main>#s', $html, $main))->toBe(1);

    return (string) preg_replace('/value="[^"]*"/', '', $main[0]);
}
