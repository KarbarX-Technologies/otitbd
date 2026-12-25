<?php

use App\Actions\JoinTrees;
use App\Enums\LinkType;
use App\Models\Memorial;
use App\Models\Person;
use App\Models\PersonMergeRequest;
use App\Models\User;
use App\Support\FamilyTree;
use App\Support\RelativeSearch;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\put;

beforeEach(fn () => config()->set('features.family_tree', true));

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

/** @return list<string> */
function namesFound(User $viewer, string $typed): array
{
    return array_map(fn (array $row): string => $row['shown']->name, (new RelativeSearch($viewer->refresh()))->named($typed));
}

/** @return list<string|null>|null */
function wayNames(User $viewer, Person $to): ?array
{
    $way = (new RelativeSearch($viewer->refresh()))->wayTo($to->slug);

    return $way === null ? null : array_map(fn (?array $step): ?string => $step === null ? null : $step['shown']->name, $way);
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

it('finds everyone in the viewer\'s own trees, with the relation', function () {
    ['user' => $user, 'father' => $father, 'root' => $root] = findable('ক');

    actingAs($user)->post(route('find.search'), ['name' => 'বাবা'])->assertOk()
        ->assertSee('বাবা ক')->assertSee(__('find.yours', ['relation' => 'ভাই']))->assertSee(route('find.way', $father->slug));
    expect(namesFound($user, 'পাতা'))->toBe(['পাতা ক'])
        ->and(namesFound($user, 'চাচা'))->toBe([], 'oneself is not a relative')
        ->and(wayNames($user, $root))->toBe(['চাচা ক', 'দাদা ক', 'বাবা ক', 'পাতা ক']);
});

it('finds the dead of a joined family, also beyond someone hidden', function () {
    [$one, $two] = joinedPair();

    expect(namesFound($one['user'], 'সন্তান'))->toBe(['সন্তান ক', 'সন্তান খ'])
        ->and(namesFound($one['user'], 'বাবা'))->toBe(['বাবা ক', 'বাবা খ'])
        ->and(wayNames($one['user'], $two['child']))->toBe(['চাচা ক', 'দাদা ক', 'বাবা খ', null, 'সন্তান খ']);
});

it('never gives away who a hidden person is', function () {
    [$one, $two] = joinedPair();
    $secrets = ['পাতা খ', $two['root']->slug, $two['page']->slug, 'চাচা খ', $two['uncle']->slug];

    actingAs($one['user']);
    $pages = [
        post(route('find.search'), ['name' => 'সন্তান']),
        get(route('find.way', $two['child']->slug))->assertSee(__('find.a_relative')),
        post(route('find.search'), ['name' => 'বাবা']),
    ];
    foreach ($pages as $page) {
        $page->assertOk();
        foreach ($secrets as $secret) {
            $page->assertDontSee($secret);
        }
    }
    get(route('find.way', $two['root']->slug))->assertNotFound();
    get(route('find.way', $two['uncle']->slug))->assertNotFound();
    get(route('find.way', $one['uncle']->slug))->assertNotFound();
    get(route('find.way', 'nobody'))->assertNotFound();
});

it('answers the same for nobody, hidden and not related', function () {
    [$one] = joinedPair();
    $stranger = findable('গ', now()->toDateTimeString());
    // What was typed, the tokens and the fonts (sent once in a test run) differ; nothing else may.
    $answers = array_map(function (string $typed) use ($one): string {
        $html = (string) actingAs($one['user'])->post(route('find.search'), ['name' => $typed])->assertOk()->assertSee(__('find.nobody'))->getContent();

        return (string) preg_replace(['/value="[^"]*"/', '/nonce="[^"]*"/', '/content="[^"]*"/', '/<link rel="preload"[^>]*>\s*/'], '', $html);
    }, ['নেইকেউ', 'পাতা খ', 'চাচা খ', 'চাচা গ', 'সন্তান গ']);

    expect(array_unique($answers))->toHaveCount(1)
        ->and(wayNames($one['user'], $stranger['child']))->toBeNull();
});

it('finds someone living only while they have turned it on', function () {
    [$one, $two] = joinedPair();
    ['user' => $theirs, 'uncle' => $uncle] = $two;
    expect(namesFound($one['user'], 'চাচা'))->toBe([]);

    actingAs($theirs)->put(route('find.allow'), ['allow' => '1'])->assertRedirect(route('account.edit').'#findable');
    expect(namesFound($one['user'], 'চাচা'))->toBe(['চাচা খ'])
        ->and(wayNames($one['user'], $uncle))->toBe(['চাচা ক', 'দাদা ক', 'চাচা খ']);

    // The name and the relation, nothing more; and no drawing changes.
    actingAs($one['user'])->get(route('find.way', $uncle->slug))->assertOk()->assertSee('চাচা খ')
        ->assertDontSee(route('people.show', $uncle))->assertDontSee('১৯৬০')->assertDontSee('1960');
    get(route('people.show', $uncle))->assertNotFound();
    expect(FamilyTree::open($one['page'], $one['user'])->people->has($uncle->id))->toBeFalse();

    actingAs($theirs)->put(route('find.allow'), ['allow' => '0']);
    expect(namesFound($one['user'], 'চাচা'))->toBe([])->and(wayNames($one['user'], $uncle))->toBeNull();
    actingAs($theirs)->put(route('find.allow'), ['allow' => '1']);
    expect(namesFound($one['user'], 'চাচা'))->toBe(['চাচা খ']);
});

it('does not find someone who is under 18, has no year, or has not claimed the entry', function (array $change) {
    [$one, $two] = joinedPair(now()->toDateTimeString());
    expect(namesFound($one['user'], 'চাচা'))->toBe(['চাচা খ']);
    $two['uncle']->forceFill($change)->save();
    expect(namesFound($one['user'], 'চাচা'))->toBe([]);

    $two['user']->forceFill(['findable_at' => null])->save();
    actingAs($two['user'])->get(route('account.edit'))->assertOk()
        ->assertSee(__('find.not_yet_'.(array_key_exists('user_id', $change) ? 'unclaimed' : 'age')))->assertDontSee(__('find.turn_on'));
    put(route('find.allow'), ['allow' => '1']);
    expect($two['user']->refresh()->findable_at)->toBeNull();
})->with([
    'under 18' => [['birth_year' => 2015]],
    'no year' => [['birth_year' => null]],
    'not claimed' => [['user_id' => null]],
]);

it('does not find someone living whom another joined family calls passed away', function () {
    [$one, $two] = joinedPair(now()->toDateTimeString());
    $entry = relativeOn($one['page'], ['name_bn' => 'মৃত বলা', 'gender' => 'male']);
    linkUp(LinkType::ParentOf, $one['grandfather'], $entry);
    PersonMergeRequest::query()->forceCreate(['person_id' => $entry->id, 'duplicate_id' => $two['uncle']->id, 'status' => 'joined']);

    // The viewer's own family still sees its own entry, by its own name.
    expect(namesFound($one['user'], 'চাচা'))->toBe([])->and(namesFound($one['user'], 'মৃত'))->toBe(['মৃত বলা']);
});

it('lets nobody else in: a visitor, a stranger, someone waiting', function () {
    [$one, $two] = joinedPair(now()->toDateTimeString());
    get(route('find.index'))->assertRedirect(route('login'));
    post(route('find.search'), ['name' => 'বাবা'])->assertRedirect(route('login'));
    get(route('find.way', $two['child']->slug))->assertRedirect(route('login'));

    foreach ([User::factory()->create(), memberOf($one['page'], ['status' => 'pending']), User::factory()->create(['is_admin' => true])] as $other) {
        relativeOn($one['page'], ['name_bn' => 'অন্য', 'is_living' => true, 'user_id' => $other->id]);
        expect(namesFound($other, 'বাবা'))->toBe([])->and(wayNames($other, $two['child']))->toBeNull();
    }
});

it('works for the owner, and asks whoever has no entry to say who they are', function () {
    [$one, $two] = joinedPair();
    $owner = $one['page']->owner;
    actingAs($owner)->post(route('find.search'), ['name' => 'বাবা'])->assertOk()->assertSee(__('find.who_are_you'))->assertDontSee('বাবা খ');

    $entry = relativeOn($one['page'], ['name_bn' => 'মালিক', 'is_living' => true, 'user_id' => $owner->id]);
    linkUp(LinkType::ParentOf, $one['root'], $entry);
    expect(namesFound($owner, 'বাবা'))->toBe(['বাবা ক', 'বাবা খ'])
        ->and(wayNames($owner, $two['father']))->toBe(['মালিক', 'পাতা ক', 'বাবা ক', 'দাদা ক', 'বাবা খ']);
});

it('ends what went through a join when the trees part', function () {
    [$one, $two, $request] = joinedPair(now()->toDateTimeString());
    expect(namesFound($one['user'], 'চাচা'))->toBe(['চাচা খ']);
    app(JoinTrees::class)->part($request, $two['page']->owner);

    expect(namesFound($one['user'], 'চাচা'))->toBe([])->and(namesFound($one['user'], 'বাবা'))->toBe(['বাবা ক'])
        ->and(wayNames($one['user'], $two['child']))->toBeNull();
});

it('links only to those who are in the tree the viewer sees', function () {
    [$one, $two] = joinedPair(now()->toDateTimeString());
    $html = (string) actingAs($one['user'])->get(route('find.way', $two['uncle']->slug))->assertOk()->getContent();

    expect($html)->toContain('person='.$one['grandfather']->slug);
    expect($html)->not->toContain($two['uncle']->slug);
});

it('asks for two letters, not counting vowel signs, and shows twenty at most', function () {
    ['user' => $user, 'page' => $page, 'grandfather' => $grandfather] = findable('ক');
    foreach (range(1, 22) as $i) {
        linkUp(LinkType::ParentOf, $grandfather, relativeOn($page, ['name_bn' => "নমুনা $i"]));
    }
    actingAs($user)->post(route('find.search'), ['name' => 'কি'])->assertSee(__('find.short'));
    post(route('find.search'), ['name' => ['x']])->assertOk()->assertSee(__('find.short'));
    $html = (string) post(route('find.search'), ['name' => 'নমুনা'])->assertSee(__('tree.search_more', ['count' => '২']))->getContent();
    expect(substr_count($html, '/my/find/'))->toBe(RelativeSearch::MOST);
});

it('limits searches, and keeps its own count', function () {
    ['user' => $user, 'father' => $father] = findable('ক');
    actingAs($user);
    get(route('find.way', $father->slug))->assertOk()->assertHeader('X-RateLimit-Remaining', '59');
    post(route('find.search'), ['name' => 'বাবা'])->assertHeader('X-RateLimit-Limit', '30')->assertHeader('X-RateLimit-Remaining', '29');
    expect((string) get(route('find.index'))->headers->get('Cache-Control'))->toContain('no-store');
});

it('is not there while the family tree is off', function () {
    ['user' => $user] = findable('ক');
    config()->set('features.family_tree', false);
    actingAs($user)->get(route('find.index'))->assertNotFound();
    get(route('my.memorials'))->assertOk()->assertDontSee('/my/find');
    get(route('account.edit'))->assertOk()->assertDontSee(__('find.switch'));
});

it('takes few queries, however many families have joined', function () {
    $count = function (User $user): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        (new RelativeSearch($user))->named('সন্তান');
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };
    $one = findable('ক');
    $two = findable('খ');
    joinAs($one['grandfather'], $two['grandfather']);
    $few = $count($one['user']->refresh());
    foreach (['গ', 'ঘ'] as $name) {
        joinAs($one['grandfather'], findable($name)['grandfather']);
    }

    expect($count($one['user']->refresh()))->toBeLessThanOrEqual($few + 4)
        ->and(namesFound($one['user'], 'সন্তান'))->toHaveCount(4);
});
