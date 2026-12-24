<?php

use App\Enums\Gender;
use App\Enums\LinkType;
use App\Models\FamilyLink;
use App\Models\Memorial;
use App\Models\Person;
use App\Models\User;
use App\Support\FamilyTree;
use Illuminate\Support\Facades\Auth;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

beforeEach(fn () => config()->set('features.family_tree', true));

/**
 * A grandfather's page: his two sons, and a child of each with a brother or sister.
 *
 * @return array{page: Memorial, owner: User, grandfather: Person, uncle: Person, father: Person, he: Person, sister: Person, she: Person, son: Person}
 */
function twoCousins(): array
{
    $owner = User::factory()->create();
    $page = familyPage(['owner_id' => $owner->id]);
    $grandfather = Person::ofPage($page);
    $grandfather->update(['gender' => Gender::Male]);
    $add = fn (string $name, string $gender): Person => relativeOn($page, ['name_bn' => $name, 'gender' => $gender]);
    $family = ['page' => $page, 'owner' => $owner, 'grandfather' => $grandfather, 'uncle' => $add('চাচা', 'male'), 'father' => $add('বাবা', 'male'),
        'he' => $add('রাশেদ', 'male'), 'sister' => $add('রুমা', 'female'), 'she' => $add('তানিয়া', 'female'), 'son' => $add('ছোটন', 'male')];
    foreach ([['grandfather', 'uncle'], ['grandfather', 'father'], ['father', 'he'], ['father', 'sister'], ['uncle', 'she'], ['he', 'son']] as [$parent, $child]) {
        linkUp(LinkType::ParentOf, $family[$parent], $family[$child]);
    }

    return $family;
}

/** @return array<string, string> what the form sends */
function marries(Person $to, ?string $slug, string $as = 'wife'): array
{
    return ['to' => $to->slug, 'relation' => $as, 'in_tree' => (string) $slug];
}

function weddings(): int
{
    return FamilyLink::query()->where('type', LinkType::SpouseOf)->count();
}

it('marries two cousins who are both in the tree, without a new name', function () {
    ['page' => $page, 'owner' => $owner, 'he' => $he, 'she' => $she] = twoCousins();
    $people = Person::query()->count();

    actingAs($owner)->post(route('memorials.family.store', $page), marries($he, $she->slug))
        ->assertSessionHasNoErrors()->assertRedirect();

    expect(Person::query()->count())->toBe($people)
        ->and(FamilyTree::open($page, $owner)->areSpouses($he, $she))->toBeTrue();
    foreach (['memorials.family', 'memorials.family.tree', 'memorials.family.both'] as $route) {
        get(route($route, [$page, 'person' => $he->slug]))->assertOk()->assertSee('তানিয়া');
    }
});

it('offers only those it can be', function () {
    ['page' => $page, 'owner' => $owner, 'he' => $he, 'she' => $she, 'sister' => $sister, 'uncle' => $uncle, 'son' => $son] = twoCousins();
    $daughter = relativeOn($page, ['gender' => 'female']);
    linkUp(LinkType::ParentOf, $son, $daughter);
    $wife = relativeOn($page, ['gender' => 'female']);
    linkUp(LinkType::SpouseOf, $he, $wife);
    $unknown = relativeOn($page, ['gender' => null]);
    linkUp(LinkType::SpouseOf, $uncle, $unknown);

    $form = actingAs($owner)->get(route('memorials.family.add', [$page, 'to' => $he->slug, 'as' => 'wife']))
        ->assertOk()->assertSee(__('tree.in_tree'));
    expect($form->viewData('inTree')->pluck('id')->sort()->values()->all())->toBe([$she->id, $unknown->id]);

    foreach ([$he, $sister, $uncle, $daughter, $wife] as $not) {
        actingAs($owner)->post(route('memorials.family.store', $page), marries($he, $not->slug))->assertSessionHasErrors('in_tree');
    }
    expect(weddings())->toBe(2);
});

it('learns from the word who was not known, and refuses a word that does not fit', function () {
    ['page' => $page, 'owner' => $owner, 'he' => $he, 'uncle' => $uncle, 'she' => $she] = twoCousins();
    $unknown = relativeOn($page, ['gender' => null]);
    linkUp(LinkType::ParentOf, $uncle, $unknown);
    $store = route('memorials.family.store', $page);

    // Of someone unknown both words are offered, so the word itself must fit.
    actingAs($owner)->post($store, marries($unknown, $he->slug, 'wife'))->assertSessionHasErrors('relation');
    expect(weddings())->toBe(0);

    actingAs($owner)->post($store, marries($he, $unknown->slug))->assertSessionHasNoErrors();
    expect($unknown->refresh()->gender)->toBe(Gender::Female)
        ->and($she->refresh()->gender)->toBe(Gender::Female);
});

it('does not marry into another owner\'s page, also when the two are joined', function () {
    ['page' => $page, 'owner' => $owner, 'he' => $he, 'father' => $father] = twoCousins();
    $member = memberOf($page);
    $theirs = Memorial::factory()->create(['owner_id' => User::factory()->create()->id]);
    $root = Person::ofPage($theirs);
    $root->update(['gender' => Gender::Female]);
    linkUp(LinkType::SpouseOf, $father, $root);
    $stranger = relativeOn($theirs, ['gender' => 'female']);
    linkUp(LinkType::ParentOf, $root, $stranger);

    foreach ([$owner, $member] as $user) {
        $tree = FamilyTree::open($page, $user);
        expect($tree->find($stranger->slug))->not->toBeNull();
        actingAs($user)->post(route('memorials.family.store', $page), marries($he, $stranger->slug))->assertSessionHasErrors('in_tree');
    }
    expect(weddings())->toBe(1);
});

it('marries across two pages of one owner, but not for a member of only one', function () {
    ['page' => $page, 'owner' => $owner, 'he' => $he, 'father' => $father] = twoCousins();
    $member = memberOf($page);
    $second = Memorial::factory()->create(['owner_id' => $page->owner_id]);
    $root = Person::ofPage($second);
    linkUp(LinkType::SpouseOf, $father, $root);
    $niece = relativeOn($second, ['gender' => 'female']);
    linkUp(LinkType::ParentOf, $root, $niece);

    actingAs($member)->post(route('memorials.family.store', $page), marries($he, $niece->slug))->assertSessionHasErrors('in_tree');
    actingAs($owner)->post(route('memorials.family.store', $page), marries($he, $niece->slug))->assertSessionHasNoErrors();
    expect(weddings())->toBe(2);
});

it('does not marry anyone for a visitor or a stranger', function () {
    ['page' => $page, 'he' => $he, 'she' => $she] = twoCousins();
    $store = route('memorials.family.store', $page);

    Auth::logout();
    \Pest\Laravel\post($store, marries($he, $she->slug));
    actingAs(User::factory()->create())->post($store, marries($he, $she->slug))->assertNotFound();
    expect(weddings())->toBe(0);
});

it('looks at the list only for a wife or husband, and adds a new name when nobody is chosen', function (string $as, bool $isChosen) {
    ['page' => $page, 'owner' => $owner, 'he' => $he, 'she' => $she] = twoCousins();
    $people = Person::query()->count();

    actingAs($owner)->post(route('memorials.family.store', $page), [
        ...marries($he, $isChosen ? $she->slug : null, $as), 'name_bn' => 'নতুন', 'living' => 'no',
    ])->assertSessionHasNoErrors();

    expect(Person::query()->count())->toBe($people + 1);
})->with([['daughter', true], ['wife', false]]);
