<?php

use App\Actions\JoinTrees;
use App\Actions\LinkPeople;
use App\Actions\RemovePerson;
use App\Enums\JoinStatus;
use App\Enums\LinkType;
use App\Models\FamilyLink;
use App\Models\Memorial;
use App\Models\Person;
use App\Models\PersonMergeRequest;
use App\Models\User;
use App\Support\FamilyTree;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\delete;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\put;

/**
 * A family-only page whose person has passed away, with a father who is only a name, and an uncle
 * living and one passed away.
 *
 * @return array{page: Memorial, owner: User, root: Person, father: Person, uncle: Person, living: Person, grandfather: Person}
 */
function familyNamed(string $name, string $visibility = 'family'): array
{
    $owner = User::factory()->create(['name' => "মালিক $name"]);
    $page = Memorial::factory()->create(['owner_id' => $owner->id, 'visibility' => $visibility, 'name_bn' => "পাতা $name"]);
    $root = Person::ofPage($page);
    $father = relativeOn($page, ['name_bn' => "বাবা $name"]);
    $uncle = relativeOn($page, ['name_bn' => "চাচা $name"]);
    $living = relativeOn($page, ['name_bn' => "জীবিত $name", 'is_living' => true, 'birth_year' => 1960, 'phone' => '+8801712345678']);
    linkUp(LinkType::ParentOf, $father, $root);
    $grandfather = relativeOn($page, ['name_bn' => "দাদা $name"]);
    foreach ([$father, $uncle, $living] as $son) {
        linkUp(LinkType::ParentOf, $grandfather, $son);
    }

    return compact('page', 'owner', 'root', 'father', 'uncle', 'living', 'grandfather');
}

/**
 * Join two entries through the action, as the two owners would.
 *
 * @param  array<string, string>  $answers
 */
function joinTrees(Person $one, Person $two, array $answers = []): PersonMergeRequest
{
    $join = app(JoinTrees::class);
    $join->ask($one, $one->home->owner);
    $request = PersonMergeRequest::query()->latest('id')->firstOrFail();
    $join->choose($request, $two, $two->home->owner, $answers);
    $join->decide($request->refresh(), $one->home->owner, true);

    return $request->refresh();
}

function expectJoinRefused(string $why, Closure $try): void
{
    $before = PersonMergeRequest::query()->joined()->count();
    expect($try)->toThrow(ValidationException::class, __('join.errors.'.$why));
    expect(PersonMergeRequest::query()->joined()->count())->toBe($before);
}

/**
 * @param  list<string>  $these
 * @param  list<string>  $never
 */
function expectSeen(Memorial $page, ?User $viewer, array $these, array $never): void
{
    $seen = seenIn($page, $viewer);
    expect(array_values(array_diff($these, $seen)))->toBe([], 'missing')
        ->and(array_values(array_intersect($never, $seen)))->toBe([], 'must stay hidden');
}

/** @return list<string> */
function seenIn(Memorial $page, ?User $viewer): array
{
    return FamilyTree::open($page->refresh(), $viewer)->people->map(fn (Person $person): string => $person->name_bn)->sort()->values()->all();
}

it('shows the joined family only those who passed away and have only a name', function () {
    ['page' => $a, 'owner' => $owner, 'grandfather' => $one] = familyNamed('ক');
    ['page' => $b, 'grandfather' => $two] = familyNamed('খ');
    $member = memberOf($a);
    $before = seenIn($a, $owner);

    $request = joinTrees($one, $two);

    $all = [...$before, 'চাচা খ', 'বাবা খ'];
    sort($all);
    expect($before)->toHaveCount(5);
    foreach ([$owner, $member] as $viewer) {
        // The page's own person has a family-only page, so that stays hidden, as the living do.
        expect(seenIn($a, $viewer))->toEqualCanonicalizing($all);
        expectSeen($a, $viewer, [], ['জীবিত খ', 'পাতা খ', 'দাদা খ']);
    }
    expectSeen($b, $b->owner, ['চাচা ক', 'বাবা ক', 'জীবিত খ'], ['জীবিত ক', 'পাতা ক', 'দাদা ক']);

    app(JoinTrees::class)->part($request, $b->owner);
    expect(seenIn($a, $owner))->toBe($before)->and($request->refresh()->status)->toBe(JoinStatus::Parted);
});

it('shows visitors no more than before, also when they are the other family', function () {
    ['page' => $a, 'grandfather' => $one] = familyNamed('ক', 'public');
    ['page' => $b, 'grandfather' => $two, 'owner' => $other] = familyNamed('খ');
    $guest = seenIn($a, null);
    joinTrees($one, $two);

    expectSeen($a, null, [], ['চাচা খ']);
    expect(seenIn($a, null))->toBe($guest)
        ->and(seenIn($a, User::factory()->create()))->toBe($guest)
        ->and(seenIn($a, memberOf($a, ['status' => 'pending'])))->toBe($guest)
        ->and(seenIn($a, User::factory()->create(['is_admin' => true])))->toBe($guest)
        ->and(seenIn($a, $other))->not->toContain('জীবিত ক');
});

it('draws the shared person once, by the entry of the family that looks', function () {
    ['page' => $a, 'owner' => $owner, 'grandfather' => $one, 'uncle' => $uncle] = familyNamed('ক');
    ['page' => $b, 'grandfather' => $two, 'uncle' => $theirs] = familyNamed('খ');
    joinTrees($one, $two);

    $tree = FamilyTree::open($a, $owner);
    expect($tree->childrenOf($one)->pluck('id')->all())->toContain($uncle->id, $theirs->id)
        ->and($tree->people->has($two->id))->toBeFalse()
        ->and($tree->parentsOf($theirs)->sole()->id)->toBe($one->id)
        ->and($tree->isFromJoinedFamily($theirs))->toBeTrue()
        ->and($tree->isFromJoinedFamily($uncle))->toBeFalse()
        ->and($tree->homeFor($theirs))->toBeNull()
        ->and(FamilyTree::open($b, $b->owner)->people->has($two->id))->toBeTrue();
});

it('never gives the joined family a phone number, a form or an address of the other', function () {
    config()->set('features.family_tree', true);
    ['page' => $a, 'owner' => $owner, 'grandfather' => $one] = familyNamed('ক');
    ['page' => $b, 'grandfather' => $two, 'uncle' => $theirs, 'living' => $living] = familyNamed('খ');
    joinTrees($one, $two);

    actingAs($owner);
    foreach (['memorials.family', 'memorials.family.tree', 'memorials.family.both'] as $route) {
        get(route($route, [$a, 'person' => $theirs->slug]))->assertOk()->assertSee('চাচা খ')
            ->assertDontSee('জীবিত খ')->assertDontSee('01712345678')->assertDontSee(route('people.show', $theirs))->assertDontSee($b->slug);
        get(route($route, [$a, 'person' => $living->slug]))->assertNotFound();
    }
    foreach ([$theirs, $two, $living] as $person) {
        get(route('people.show', $person))->assertNotFound();
        put(route('people.update', $person), ['name_bn' => 'বদল'])->assertNotFound();
        delete(route('people.destroy', $person))->assertNotFound();
        post(route('people.join', $person))->assertNotFound();
    }
    get(route('memorials.family.add', [$a, 'to' => $theirs->slug]))->assertNotFound();
    post(route('memorials.family.store', $a), ['to' => $theirs->slug, 'relation' => 'son', 'name_bn' => 'নতুন', 'living' => 'no'])->assertNotFound();
    get(route('memorials.family', $b))->assertNotFound();
});

it('adds only to one\'s own family next to people of the joined one', function () {
    config()->set('features.family_tree', true);
    ['page' => $a, 'owner' => $owner, 'grandfather' => $one] = familyNamed('ক');
    ['page' => $b, 'grandfather' => $two] = familyNamed('খ');
    $top = relativeOn($b, ['name_bn' => 'পরদাদা খ']);
    linkUp(LinkType::ParentOf, $top, $two);
    joinTrees($one, $two);

    actingAs($owner);
    // His father is known only from the other tree, so a brother has nobody of this family to be linked to.
    post(route('memorials.family.store', $a), ['to' => $one->slug, 'relation' => 'brother', 'name_bn' => 'নতুন ভাই', 'living' => 'no'])
        ->assertSessionHasErrors(['relation' => __('tree.errors.parent_first')]);
    post(route('memorials.family.store', $a), ['to' => $one->slug, 'relation' => 'son', 'name_bn' => 'নতুন ছেলে', 'living' => 'no'])->assertSessionHasNoErrors();
    expect(FamilyLink::query()->where('from_person_id', $two->id)->count())->toBe(3)
        ->and(seenIn($a, $owner))->toContain('পরদাদা খ', 'নতুন ছেলে');
    get(route('memorials.family.children', [$a, 'to' => $one->slug]))->assertOk()->assertSee('নতুন ছেলে')->assertDontSee('চাচা খ');
});

it('passes on through three families, and stops when the middle one parts', function () {
    ['page' => $a, 'owner' => $owner, 'grandfather' => $one] = familyNamed('ক');
    ['page' => $b, 'grandfather' => $two, 'uncle' => $uncle] = familyNamed('খ');
    ['page' => $c, 'grandfather' => $three] = familyNamed('গ');
    joinTrees($one, $two);
    $second = joinTrees($uncle, $three);

    expectSeen($a, $owner, ['চাচা খ', 'চাচা গ'], ['জীবিত গ', 'দাদা গ']);
    expectSeen($c, $c->owner, ['চাচা ক'], ['জীবিত ক', 'জীবিত খ']);

    app(JoinTrees::class)->part($second, $b->owner);
    expectSeen($a, $owner, ['চাচা খ'], ['চাচা গ']);
});

it('keeps from the others someone whom one family still calls living', function () {
    ['page' => $a, 'owner' => $owner, 'grandfather' => $one, 'uncle' => $uncle] = familyNamed('ক');
    ['page' => $b, 'grandfather' => $two, 'uncle' => $theirs] = familyNamed('খ');
    ['page' => $c, 'grandfather' => $three, 'uncle' => $third] = familyNamed('গ');
    joinTrees($one, $two);
    joinTrees($two, $three);
    joinTrees($theirs, $third);
    expect(seenIn($a, $owner))->toContain('চাচা খ');

    $third->update(['is_living' => true]);
    expectSeen($a, $owner, [], ['চাচা খ', 'চাচা গ']);
    expectSeen($b, $b->owner, ['চাচা খ'], []);
});

it('asks about fathers, mothers and spouses who passed away, and their parents in turn', function () {
    ['root' => $one, 'father' => $father, 'grandfather' => $grandfather] = familyNamed('ক');
    ['root' => $two, 'father' => $theirFather, 'grandfather' => $theirGrandfather] = familyNamed('খ');
    $join = app(JoinTrees::class);
    $names = fn (array $answers): array => array_map(fn (array $question): string => $question['who']->name_bn, $join->questions($one, $two, $answers));

    expect($names([]))->toBe(['বাবা ক'])
        ->and($names([$father->slug => $theirFather->slug]))->toBe(['বাবা ক', 'দাদা ক'])
        ->and($names([$father->slug => 'no']))->toBe(['বাবা ক']);

    expectJoinRefused('answer_all', fn () => joinTrees($one, $two, [$father->slug => $theirFather->slug]));
    expectJoinRefused('two_fathers', fn () => joinTrees($one, $two, [$father->slug => 'no']));
    $request = joinTrees($one, $two, [$father->slug => $theirFather->slug, $grandfather->slug => $theirGrandfather->slug]);
    expect($request->parts()->pluck('status')->all())->toBe([JoinStatus::Joined, JoinStatus::Joined]);

    app(JoinTrees::class)->part($request->parts->firstOrFail(), $two->home->owner);
    expect(PersonMergeRequest::query()->joined()->count())->toBe(0);
});

it('does not tell the other family of a living parent, not even by refusing', function () {
    ['root' => $one, 'father' => $father] = familyNamed('ক');
    ['page' => $b, 'root' => $two, 'father' => $theirFather] = familyNamed('খ');
    $father->update(['is_living' => true]);

    expect(app(JoinTrees::class)->questions($one, $two))->toBe([]);
    joinTrees($one, $two);
    expect(seenIn($b, $b->owner))->not->toContain('বাবা ক')
        ->and(FamilyTree::open($b, $b->owner)->parentsOf($two)->pluck('id')->all())->toBe([$theirFather->id]);

    // Later he is marked as passed away: each family still sees one father, its own.
    $father->update(['is_living' => false]);
    expect(FamilyTree::open($b, $b->owner)->parentsOf($two)->pluck('id')->all())->toBe([$theirFather->id]);
});

it('refuses two entries that cannot be one person', function () {
    ['page' => $a, 'owner' => $owner, 'uncle' => $one, 'living' => $living, 'grandfather' => $top, 'father' => $father] = familyNamed('ক');
    ['page' => $b, 'uncle' => $two, 'grandfather' => $theirTop, 'father' => $theirFather, 'living' => $theirLiving] = familyNamed('খ');
    $wife = relativeOn($b, ['name_bn' => 'দাদি খ', 'gender' => 'female']);
    linkUp(LinkType::SpouseOf, $theirTop, $wife);
    $mine = Memorial::factory()->familyOnly()->create(['owner_id' => $owner->id]);

    expectJoinRefused('gender', fn () => joinTrees($one, $wife));
    expectJoinRefused('one_living', fn () => joinTrees($living, $theirTop));
    expectJoinRefused('not_you', fn () => joinTrees($living, $theirLiving));
    expectJoinRefused('one_owner', fn () => joinTrees($top, relativeOn($mine)));

    joinTrees($top, $theirTop);
    expectJoinRefused('already', fn () => joinTrees($top, $theirTop));
    expectJoinRefused('twice', fn () => joinTrees($one, $theirTop));
    // Their grandfather's son is his own father.
    expectJoinRefused('mismatch', function () use ($b, $a, $top, $theirTop) {
        $child = relativeOn($a, ['name_bn' => 'নাতি']);
        $parent = relativeOn($b, ['name_bn' => 'পরদাদা']);
        linkUp(LinkType::ParentOf, $top, $child);
        linkUp(LinkType::ParentOf, $parent, $theirTop);
        joinTrees($child, $parent);
    });
    joinTrees($father, $theirFather);
});

it('refuses a link that would make someone their own ancestor through a joined tree', function () {
    ['page' => $a, 'owner' => $owner, 'grandfather' => $top, 'uncle' => $uncle] = familyNamed('ক');
    ['page' => $b, 'grandfather' => $theirTop, 'uncle' => $theirUncle] = familyNamed('খ');
    $child = relativeOn($a, ['name_bn' => 'ছেলে']);
    $request = joinTrees($child, $theirTop);
    // In their tree the uncle is below; in ours nobody is above him yet.
    $below = relativeOn($a, ['name_bn' => 'নিচের জন']);
    joinTrees($below, $theirUncle, []);

    expect(fn () => app(LinkPeople::class)->handle(LinkType::ParentOf, $below, $child, $owner))
        ->toThrow(ValidationException::class, __('tree.errors.mismatch'));
});

it('ends the join when an entry or a page is removed', function (string $how) {
    ['page' => $a, 'owner' => $owner, 'grandfather' => $one, 'uncle' => $uncle] = familyNamed('ক');
    ['page' => $b, 'grandfather' => $two, 'uncle' => $theirs] = familyNamed('খ');
    joinTrees($uncle, $theirs, [$one->slug => $two->slug]);
    if ($how === 'own page') {
        // They have a page of their own, which stays when they leave this tree.
        $theirs->update(['memorial_id' => Memorial::factory()->create(['owner_id' => $b->owner_id])->id]);
    }
    match ($how) {
        'page' => $b->delete(),
        default => app(RemovePerson::class)->handle($theirs),
    };

    expect(PersonMergeRequest::query()->count())->toBe(0)->and(seenIn($a, $owner))->toHaveCount(5);
})->with(['entry', 'own page', 'page']);

it('ends the join of someone with a page of their own when the tree\'s page is deleted', function () {
    ['page' => $a, 'owner' => $owner, 'grandfather' => $one] = familyNamed('ক');
    ['page' => $b, 'grandfather' => $two] = familyNamed('খ');
    $two->update(['memorial_id' => Memorial::factory()->create(['owner_id' => $b->owner_id])->id]);
    joinTrees($one, $two);
    $b->delete();

    expect($two->refresh()->home_memorial_id)->toBe($two->memorial_id)->and(PersonMergeRequest::query()->count())->toBe(0);
});

it('opens joined trees in few queries', function () {
    ['page' => $a, 'owner' => $owner, 'grandfather' => $one] = familyNamed('ক');
    $last = $one;
    foreach (['খ', 'গ'] as $name) {
        ['grandfather' => $next, 'uncle' => $uncle] = familyNamed($name);
        joinTrees($last, $next);
        $last = $uncle;
    }
    DB::enableQueryLog();
    FamilyTree::open($a, $owner);

    expect(count(DB::getQueryLog()))->toBeLessThan(20);
});
