<?php

use App\Enums\LinkType;
use App\Enums\Visibility;
use App\Models\Memorial;
use App\Models\Person;
use App\Models\User;
use App\Support\FamilyBracket;
use App\Support\FamilyTree;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

beforeEach(fn () => config()->set('features.family_tree', true));

/** Link a couple and their children; without a second parent, only the children. */
function familyOf(Person $one, ?Person $two, Person ...$children): void
{
    if ($two !== null) {
        linkUp(LinkType::SpouseOf, $one, $two);
    }
    foreach (array_filter([$one, $two]) as $parent) {
        foreach ($children as $child) {
            linkUp(LinkType::ParentOf, $parent, $child);
        }
    }
}

/**
 * The page's person and his wife, the parents, grandparents, brothers and sisters of both, and two children.
 *
 * @return array{page: Memorial, people: array<string, Person>}
 */
function twoFamilies(): array
{
    $page = familyPage(['name_bn' => 'কামাল আহমেদ']);
    $p = ['me' => Person::ofPage($page)];
    $p['me']->update(['gender' => 'male']);
    foreach (['wife' => 'female', 'father' => 'male', 'mother' => 'female', 'brother' => 'male', 'grandfather' => 'male', 'grandmother' => 'female', 'uncle' => 'male',
        'wifes-father' => 'male', 'wifes-mother' => 'female', 'wifes-sister' => 'female', 'wifes-grandfather' => 'male', 'wifes-uncle' => 'male', 'wifes-cousin' => 'male', 'son' => 'male', 'daughter' => 'female'] as $key => $gender) {
        $p[$key] = relativeOn($page, ['gender' => $gender, 'name_bn' => "নমুনা $key"]);
    }
    familyOf($p['me'], $p['wife'], $p['son'], $p['daughter']);
    familyOf($p['father'], $p['mother'], $p['me'], $p['brother']);
    familyOf($p['grandfather'], $p['grandmother'], $p['father'], $p['uncle']);
    familyOf($p['wifes-father'], $p['wifes-mother'], $p['wife'], $p['wifes-sister']);
    familyOf($p['wifes-grandfather'], null, $p['wifes-father'], $p['wifes-uncle']);
    familyOf($p['wifes-uncle'], null, $p['wifes-cousin']);

    return ['page' => $page, 'people' => $p];
}

function bracketOf(Memorial $page, Person $chosen, ?Person $with = null): FamilyBracket
{
    return new FamilyBracket(FamilyTree::open($page, $page->owner), $chosen, $with);
}

/**
 * @param  iterable<Person>  $people
 * @return list<int>
 */
function idsOf(iterable $people): array
{
    $ids = [];
    foreach ($people as $person) {
        $ids[] = $person->id;
    }

    return $ids;
}

/** Cards of one column never touch, and all of them are inside the drawing. */
function expectRoom(FamilyBracket $bracket): void
{
    foreach (collect($bracket->cards)->groupBy('x') as $column) {
        $free = 0;
        foreach ($column->sortBy('y') as $card) {
            expect($card['y'])->toBeGreaterThanOrEqual($free);
            $free = $card['y'] + count($card['people']) * FamilyBracket::ROW + 2;
        }
        expect($free)->toBeLessThanOrEqual($bracket->height);
    }
}

it('puts the couple in the middle, with the family of each on their own side', function () {
    ['page' => $page, 'people' => $p] = twoFamilies();
    $bracket = bracketOf($page, $p['me']);
    [$his, $hers] = $bracket->halves;

    expectRoom($bracket);
    expect(idsOf($bracket->middle))->toBe([$p['me']->id, $p['wife']->id])
        ->and(idsOf($bracket->children))->toBe([$p['son']->id, $p['daughter']->id])
        ->and(idsOf($his['parents']))->toBe([$p['father']->id, $p['mother']->id])
        ->and(idsOf($his['siblings']))->toBe([$p['brother']->id])
        ->and(idsOf($his['above'][0]['parents']))->toBe([$p['grandfather']->id, $p['grandmother']->id])
        ->and(idsOf($his['above'][0]['siblings']))->toBe([$p['uncle']->id])
        ->and(idsOf($hers['parents']))->toBe([$p['wifes-father']->id, $p['wifes-mother']->id])
        ->and(idsOf($hers['siblings']))->toBe([$p['wifes-sister']->id])
        ->and(idsOf($hers['above'][0]['parents']))->toBe([$p['wifes-grandfather']->id]);
    // The husband stays on the left when the wife is the one chosen.
    expect(idsOf(bracketOf($page, $p['wife'], $p['me'])->middle))->toBe([$p['me']->id, $p['wife']->id]);
});

it('leads from anyone to their own family', function () {
    ['page' => $page, 'people' => $p] = twoFamilies();
    $open = fn (string $key) => actingAs($page->owner)->get(route('memorials.family.both', [$page, 'person' => $p[$key]->slug]))->assertOk();

    $open('me')->assertSee(e(route('memorials.family.both', [$page, 'person' => $p['wifes-father']->slug])), false);
    $open('wifes-father')->assertSee('নমুনা wifes-uncle')->assertSee('নমুনা wifes-mother')->assertDontSee('নমুনা wifes-cousin');
    $open('wifes-uncle')->assertSee('নমুনা wifes-cousin');
    $open('wifes-cousin')->assertSee('নমুনা wifes-uncle')->assertSee('নমুনা wifes-grandfather');
    foreach ($p as $person) {
        expectRoom(bracketOf($page, $person));
    }
});

it('puts someone with no partner between the father and the mother', function () {
    ['page' => $page, 'people' => $p] = twoFamilies();
    $bracket = bracketOf($page, $p['son']);

    expect(idsOf($bracket->middle))->toBe([$p['son']->id])
        ->and(idsOf($bracket->halves[0]['parents']))->toBe([$p['me']->id])
        ->and(idsOf($bracket->halves[1]['parents']))->toBe([$p['wife']->id])
        ->and(idsOf($bracket->siblings))->toBe([$p['daughter']->id]);
});

it('shows one marriage at a time, with a way to the others', function () {
    $page = familyPage();
    $root = Person::ofPage($page);
    [$first, $second, $a, $b, $c] = [relativeOn($page), relativeOn($page, ['name_bn' => 'দ্বিতীয় জন']), relativeOn($page), relativeOn($page), relativeOn($page)];
    familyOf($root, $first, $a);
    familyOf($root, $second, $b);
    linkUp(LinkType::ParentOf, $root, $c);

    expect(idsOf(bracketOf($page, $root)->children))->toBe([$a->id, $c->id])
        ->and(idsOf(bracketOf($page, $root)->otherPartners))->toBe([$second->id])
        ->and(idsOf(bracketOf($page, $root, $second)->children))->toBe([$b->id, $c->id])
        // Someone who is not a partner is not put beside them.
        ->and(bracketOf($page, $root, $a)->partner?->id)->toBe($first->id);
    actingAs($page->owner)->get(route('memorials.family.both', $page))->assertOk()
        ->assertSee(e(route('memorials.family.both', [$page, 'person' => $root->slug, 'with' => $second->slug])), false);
});

it('draws married cousins, and ends when the links go round in a circle', function () {
    $page = familyPage();
    $he = Person::ofPage($page);
    [$grandfather, $father, $uncle, $she] = [relativeOn($page), relativeOn($page), relativeOn($page), relativeOn($page)];
    familyOf($grandfather, null, $father, $uncle);
    familyOf($father, null, $he);
    familyOf($uncle, null, $she);
    linkUp(LinkType::SpouseOf, $he, $she);

    $bracket = bracketOf($page, $he);
    expectRoom($bracket);
    // The grandfather they share stands on both sides.
    expect(idsOf($bracket->halves[0]['above'][0]['parents']))->toBe(idsOf($bracket->halves[1]['above'][0]['parents']));

    linkUp(LinkType::ParentOf, $he, $grandfather);
    expectRoom(bracketOf($page, $he));
});

it('offers an empty place for parents to the family only', function () {
    $page = Memorial::factory()->create(['owner_id' => User::factory()->create()->id]);
    $root = Person::ofPage($page);
    $wife = relativeOn($page, ['gender' => 'female']);
    linkUp(LinkType::SpouseOf, $root, $wife);
    $place = e(route('memorials.family.add', [$page, 'to' => $wife->slug, 'as' => 'father']));

    get(route('memorials.family.both', $page))->assertOk()->assertDontSee($place, false);
    actingAs($page->owner)->get(route('memorials.family.both', $page))->assertOk()->assertSee($place, false);
});

it('never puts a living person in what a stranger is sent', function () {
    $page = Memorial::factory()->create(['name_bn' => 'আব্দুল মালেক']);
    $root = Person::ofPage($page);
    $wife = relativeOn($page, ['name_bn' => 'রাবেয়া খাতুন']);
    $kamal = relativeOn($page, ['name_bn' => 'কামাল হোসেন', 'is_living' => true]);
    familyOf($root, $wife, $kamal, relativeOn($page, ['name_bn' => 'হাসান মাহমুদ']));
    linkUp(LinkType::ParentOf, relativeOn($page, ['name_bn' => 'সেলিনা পারভীন', 'is_living' => true]), $wife);

    get(route('memorials.family.both', $page))->assertOk()->assertSee('noindex', false)
        ->assertSee('রাবেয়া খাতুন')->assertSee('হাসান মাহমুদ')->assertDontSee('জীবিত')
        ->assertDontSee('কামাল')->assertDontSee($kamal->slug)->assertDontSee('সেলিনা');
    get(route('memorials.family.both', [$page, 'person' => $kamal->slug]))->assertNotFound();
    // Not even through the address: the same page as without it.
    get(route('memorials.family.both', [$page, 'with' => $kamal->slug]))->assertOk()->assertDontSee('কামাল');
    get(route('memorials.family.both', [$page, 'q' => 'কামাল']))->assertOk()->assertSee(__('tree.search_none'))->assertDontSee('হোসেন');
});

it('is not found where the tree is not', function () {
    ['page' => $page] = twoFamilies();
    get(route('memorials.family.both', $page))->assertNotFound();
    actingAs(User::factory()->create())->get(route('memorials.family.both', $page))->assertNotFound();

    $page->update(['visibility' => Visibility::Link]);
    auth()->logout();
    get(route('memorials.family.both', $page))->assertNotFound();
    get(route('memorials.family.both', [$page, 'key' => $page->link_token]))->assertOk()
        ->assertSee('key='.$page->link_token, false)->assertHeader('Cache-Control', 'no-store, private');

    config()->set('features.family_tree', false);
    actingAs($page->owner)->get(route('memorials.family.both', $page))->assertNotFound();
});

it('finds people by name and leads to their family', function () {
    ['page' => $page, 'people' => $p] = twoFamilies();

    actingAs($page->owner)->get(route('memorials.family.both', [$page, 'q' => 'wifes-cousin']))->assertOk()
        ->assertSee(e(route('memorials.family.both', [$page, 'person' => $p['wifes-cousin']->slug])), false);
});

it('opens for someone among 500 people in under 20 queries', function () {
    $page = Memorial::factory()->create();
    Person::ofPage($page);
    $rows = Person::factory()->count(499)->make(['home_memorial_id' => $page->id])
        ->map(fn (Person $person, int $i) => $person->getAttributes() + ['slug' => sprintf('slug%022d', $i), 'created_at' => now(), 'updated_at' => now()]);
    Person::query()->insert($rows->all());
    $ids = Person::query()->orderBy('id')->pluck('id');
    DB::table('family_links')->insert($ids->skip(1)->map(fn (int $id, int $i) => [
        'type' => 'parent_of', 'from_person_id' => $ids[intdiv($i - 1, 3)], 'to_person_id' => $id, 'approved_at' => now(),
    ])->values()->all());
    DB::enableQueryLog();

    get(route('memorials.family.both', [$page, 'person' => sprintf('slug%022d', 40)]))->assertOk();

    expect(count(DB::getQueryLog()))->toBeLessThan(20);
});
