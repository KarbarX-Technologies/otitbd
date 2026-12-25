<?php

use App\Enums\JoinStatus;
use App\Enums\LinkType;
use App\Models\Memorial;
use App\Models\Person;
use App\Models\PersonMergeRequest;
use App\Models\User;
use App\Notifications\FamilyWaiting;
use App\Support\FamilyTree;
use Illuminate\Support\Facades\Notification;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\delete;
use function Pest\Laravel\from;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\travel;

beforeEach(fn () => config()->set('features.family_tree', true));

/**
 * Two families that share a great-grandfather, each with a son of his.
 *
 * @return array{page: Memorial, other: Memorial, one: Person, two: Person}
 */
function sharedGrandfather(): array
{
    $made = [];
    foreach (['ক', 'খ'] as $name) {
        $page = Memorial::factory()->familyOnly()->create(['name_bn' => "পাতা $name", 'owner_id' => User::factory()->create(['name' => "মালিক $name"])->id]);
        $shared = relativeOn($page, ['name_bn' => 'করিম মুন্সি', 'birth_year' => 1890, 'death_year' => 1960]);
        linkUp(LinkType::ParentOf, $shared, Person::ofPage($page));
        $son = relativeOn($page, ['name_bn' => "ছেলে $name"]);
        linkUp(LinkType::ParentOf, $shared, $son);
        $made[] = [$page, $shared];
    }

    return ['page' => $made[0][0], 'other' => $made[1][0], 'one' => $made[0][1], 'two' => $made[1][1]];
}

function linkFor(Person $person): string
{
    actingAs($person->home->owner);

    post(route('people.join', $person))->assertRedirect(route('people.show', $person));

    return (string) session('join_url');
}

it('joins two trees from the link to the yes', function () {
    Notification::fake();
    ['page' => $page, 'other' => $other, 'one' => $one, 'two' => $two] = sharedGrandfather();
    $page->owner->forceFill(['email' => 'owner@example.com', 'email_verified_at' => now()])->save();
    $url = linkFor($one);
    get(route('people.show', $one))->assertOk()->assertSee(__('join.state_sent'));

    auth()->logout();
    get($url)->assertOk()->assertSee('মালিক ক')->assertDontSee('করিম মুন্সি')->assertDontSee('পাতা ক')->assertHeader('Cache-Control', 'no-store, private');

    actingAs($other->owner);
    get($url)->assertOk()->assertSee('করিম মুন্সি')->assertSee('ছেলে খ')->assertDontSee('ছেলে ক');
    get($url.'?person='.$two->slug)->assertOk()->assertSee(__('join.facts')[2]);
    post($url, ['person' => $two->slug])->assertRedirect(route('people.show', $two));
    get(route('people.show', $two))->assertOk()->assertSee(__('join.state_answered', ['name' => 'মালিক ক']));
    $joining = PersonMergeRequest::query()->sole();
    Notification::assertSentTo($page->owner, FamilyWaiting::class);
    // Not joined yet, and the link is used up.
    expect(FamilyTree::open($page, $page->owner)->named('ছেলে খ'))->toBeEmpty();
    get($url)->assertNotFound();
    get(route('joinings.show', $joining))->assertNotFound();
    post(route('joinings.decide', $joining), ['answer' => 'yes'])->assertNotFound();

    actingAs($page->owner);
    get(route('my.memorials'))->assertOk()->assertSee(route('joinings.show', $joining));
    get(route('joinings.show', $joining))->assertOk()->assertSee('মালিক খ')->assertSee(__('join.facts')[2]);
    post(route('joinings.decide', $joining), ['answer' => 'yes'])->assertRedirect(route('memorials.family.tree', [$page, 'person' => $one->slug]));
    get(route('memorials.family.tree', [$page, 'person' => $one->slug]))->assertOk()->assertSee('ছেলে খ');
    get(route('my.memorials'))->assertDontSee(route('joinings.show', $joining));

    actingAs($other->owner);
    get(route('people.show', $two))->assertOk()->assertSee(__('join.state_joined', ['name' => 'মালিক ক']));
    delete(route('joinings.part', $joining))->assertRedirect(route('people.show', $two));
    expect($joining->refresh()->status)->toBe(JoinStatus::Parted)
        ->and(FamilyTree::open($page, $page->owner)->named('ছেলে খ'))->toBeEmpty();
});

it('lets the sender say no', function () {
    ['page' => $page, 'other' => $other, 'one' => $one, 'two' => $two] = sharedGrandfather();
    $url = linkFor($one);
    actingAs($other->owner)->post($url, ['person' => $two->slug]);
    $joining = PersonMergeRequest::query()->sole();

    actingAs($page->owner)->post(route('joinings.decide', $joining), ['answer' => 'no'])->assertRedirect(route('people.show', $one));
    expect($joining->refresh()->status)->toBe(JoinStatus::Declined);
    post(route('joinings.decide', $joining), ['answer' => 'yes'])->assertNotFound();
});

it('is only for the two owners', function () {
    ['page' => $page, 'other' => $other, 'one' => $one, 'two' => $two] = sharedGrandfather();
    foreach ([memberOf($page), $other->owner, User::factory()->create(['is_admin' => true])] as $user) {
        actingAs($user)->post(route('people.join', $one))->assertNotFound();
    }
    $url = linkFor($one);
    // The sender cannot answer their own link, nor a member or stranger for a page they do not look after.
    get($url)->assertOk()->assertSee(__('join.own_link'));
    post($url, ['person' => $two->slug])->assertNotFound();
    foreach ([memberOf($other), User::factory()->create()] as $user) {
        actingAs($user)->get($url)->assertOk()->assertSee(__('join.no_tree'))->assertDontSee('ছেলে খ');
        actingAs($user)->post($url, ['person' => $two->slug])->assertNotFound();
    }
    actingAs($other->owner)->post($url, ['person' => $two->slug]);
    $joining = PersonMergeRequest::query()->sole();
    foreach ([memberOf($page), memberOf($other), User::factory()->create()] as $user) {
        actingAs($user)->get(route('joinings.show', $joining))->assertNotFound();
        actingAs($user)->post(route('joinings.decide', $joining), ['answer' => 'yes'])->assertNotFound();
        actingAs($user)->delete(route('joinings.part', $joining))->assertNotFound();
    }
    expect($joining->refresh()->status)->toBe(JoinStatus::Chosen);
});

it('opens nothing with an old, taken back or orphaned link', function (string $why) {
    ['page' => $page, 'other' => $other, 'one' => $one, 'two' => $two] = sharedGrandfather();
    $url = linkFor($one);
    match ($why) {
        'old' => travel(15)->days(),
        'taken back' => delete(route('joinings.part', PersonMergeRequest::query()->sole())),
        default => $page->update(['owner_id' => User::factory()->create()->id]),
    };

    actingAs($other->owner);
    get($url)->assertNotFound()->assertDontSee('করিম মুন্সি');
    post($url, ['person' => $two->slug])->assertNotFound();
    expect(PersonMergeRequest::query()->whereNotNull('duplicate_id')->exists())->toBeFalse();
})->with(['old', 'taken back', 'new owner']);

it('names someone living nowhere before their own yes', function () {
    $wife = User::factory()->create(['name' => 'রিনা']);
    $page = Memorial::factory()->familyOnly()->create(['owner_id' => $wife->id]);
    $father = relativeOn($page, ['name_bn' => 'প্রয়াত শ্বশুর']);
    $husband = relativeOn($page, ['name_bn' => 'গোপন নাম', 'is_living' => true]);
    linkUp(LinkType::ParentOf, $father, $husband);
    linkUp(LinkType::ParentOf, $husband, Person::ofPage($page));
    $me = User::factory()->create(['name' => 'তারেক']);
    $own = Memorial::factory()->living()->familyOnly()->create(['owner_id' => $me->id, 'subject_user_id' => $me->id, 'name_bn' => 'তারেক নিজে']);
    $root = Person::ofPage($own);
    $brother = relativeOn($own, ['name_bn' => 'জীবিত ভাই', 'is_living' => true]);
    $dead = relativeOn($own, ['name_bn' => 'প্রয়াত বাবা']);
    linkUp(LinkType::ParentOf, $dead, $root);
    linkUp(LinkType::ParentOf, $dead, $brother);

    $url = linkFor($husband);
    expect(session('join_url'))->toBe($url);
    auth()->logout();
    get($url)->assertOk()->assertDontSee('গোপন নাম')->assertSee(__('join.from_living', ['name' => 'রিনা']));

    actingAs($me);
    get($url)->assertOk()->assertDontSee('গোপন নাম')->assertDontSee('জীবিত ভাই')->assertDontSee('প্রয়াত শ্বশুর');
    // Nobody else in the tree can be offered in their place.
    post($url, ['person' => $brother->slug])->assertSessionHasErrors(['join' => __('join.errors.not_you')]);
    get($url.'?person='.$root->slug)->assertOk()->assertDontSee('গোপন নাম')->assertSee('প্রয়াত শ্বশুর');
    post($url, ['person' => $root->slug, 'same' => [$father->slug => $dead->slug]])->assertRedirect(route('people.show', $root));

    $joining = PersonMergeRequest::query()->whereNull('part_of_id')->sole();
    actingAs($wife);
    get(route('joinings.show', $joining))->assertOk()->assertSee('তারেক নিজে')->assertDontSee('জীবিত ভাই');
    post(route('joinings.decide', $joining), ['answer' => 'yes'])->assertRedirect();

    $seen = fn (Memorial $of, User $by): array => FamilyTree::open($of, $by)->people->pluck('name_bn')->all();
    expect(array_intersect(['গোপন নাম', 'জীবিত ভাই', 'তারেক নিজে'], $seen($page, $wife)))->toBe(['গোপন নাম'])
        ->and(array_values(array_intersect(['গোপন নাম', 'জীবিত ভাই', 'তারেক নিজে'], $seen($own, $me))))->toBe(['জীবিত ভাই', 'তারেক নিজে']);
    actingAs($wife)->get(route('memorials.show', $own))->assertNotFound();
});

it('brings the question about the next parents back with the answers given', function () {
    ['other' => $other, 'one' => $one, 'two' => $two] = sharedGrandfather();
    $fathers = [];
    foreach ([$one, $two] as $i => $person) {
        $fathers[] = $father = relativeOn($person->home, ['name_bn' => "পরদাদা $i"]);
        linkUp(LinkType::ParentOf, $father, $person);
        linkUp(LinkType::ParentOf, relativeOn($person->home, ['name_bn' => "আদিপুরুষ $i"]), $father);
    }
    $url = linkFor($one);
    actingAs($other->owner);
    $form = $url.'?person='.$two->slug;
    get($form)->assertOk()->assertSee('পরদাদা 0')->assertDontSee('আদিপুরুষ 0');
    from($form)->followingRedirects()->post($url, ['person' => $two->slug, 'same' => [$fathers[0]->slug => $fathers[1]->slug]])
        ->assertOk()->assertSee(__('join.errors.answer_all'))->assertSee('আদিপুরুষ 0');
    expect(PersonMergeRequest::query()->sole()->status)->toBe(JoinStatus::Sent);
});

it('does not exist while the tree is off', function () {
    ['one' => $one] = sharedGrandfather();
    $url = linkFor($one);
    config()->set('features.family_tree', false);

    get($url)->assertNotFound();
    get(route('my.memorials'))->assertOk();
});
