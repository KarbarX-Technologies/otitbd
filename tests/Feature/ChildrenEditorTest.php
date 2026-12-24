<?php

use App\Enums\Gender;
use App\Enums\LinkType;
use App\Livewire\ChildrenEditor;
use App\Models\FamilyLink;
use App\Models\Memorial;
use App\Models\Person;
use App\Models\User;
use App\Support\FamilyTree;
use Livewire\Component;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

beforeEach(fn () => config()->set('features.family_tree', true));

/**
 * The screen for the children of $parent, or of the person the page is about.
 *
 * @return Testable<Component>
 */
function childrenOn(Memorial $page, ?Person $parent = null, ?User $user = null): Testable
{
    return Livewire::actingAs($user ?? $page->owner ?? throw new RuntimeException)
        ->test(ChildrenEditor::class, ['memorial' => $page, 'parent' => $parent ?? Person::ofPage($page)]);
}

/**
 * Fill the empty rows with these names, adding rows as needed.
 *
 * @param  Testable<Component>  $screen
 * @return Testable<Component>
 */
function typeSons(Testable $screen, string ...$names): Testable
{
    $rows = array_keys($screen->get('rows'));
    foreach ($names as $i => $name) {
        if (! isset($rows[$i])) {
            $screen->call('addRow');
            $rows = array_keys($screen->get('rows'));
        }
        foreach (['name_bn' => $name, 'gender' => 'male', 'living' => 'no'] as $field => $value) {
            $screen->set("rows.{$rows[$i]}.$field", $value);
        }
    }

    return $screen;
}

/** @return list<string> */
function childNames(Memorial $page): array
{
    $tree = FamilyTree::open($page, $page->owner);

    return array_values($tree->childrenOf($tree->root ?? throw new RuntimeException)->pluck('name_bn')->all());
}

it('adds seven children at once, the eldest first', function () {
    $page = familyPage();
    $wife = relativeOn($page, ['gender' => Gender::Female]);
    linkUp(LinkType::SpouseOf, Person::ofPage($page), $wife);
    $names = ['এক', 'দুই', 'তিন', 'চার', 'পাঁচ', 'ছয়', 'সাত'];

    typeSons(childrenOn($page), ...$names)->call('save')->assertHasNoErrors()
        ->assertRedirect(route('memorials.family', [$page, 'person' => Person::ofPage($page)->slug]));

    expect(childNames($page))->toBe($names)
        ->and(FamilyLink::query()->where('from_person_id', $wife->id)->where('type', LinkType::ParentOf)->orderBy('position')->pluck('position')->all())
        ->toBe([1, 2, 3, 4, 5, 6, 7])
        ->and(Person::query()->where('name_bn', 'এক')->sole()->only(['gender', 'is_living', 'added_by']))
        ->toBe(['gender' => Gender::Male, 'is_living' => false, 'added_by' => $page->owner_id]);
});

it('saves nobody when one row is not complete, and says which', function () {
    $page = familyPage();
    $screen = typeSons(childrenOn($page), 'এক', 'দুই');
    $second = array_keys($screen->get('rows'))[1];

    $screen->set("rows.$second.living", '')->call('save')->assertHasErrors("rows.$second.living");
    $screen->set("rows.$second.living", 'yes')->set("rows.$second.gender", '')->call('save')->assertHasErrors("rows.$second.gender");
    $screen->set("rows.$second.gender", 'male')->set("rows.$second.birth_year", '৬৫')->call('save')->assertHasErrors("rows.$second.birth_year");

    expect(Person::query()->count())->toBe(1);
});

it('saves nobody when the last one would be more than 500', function () {
    $page = familyPage();
    Person::ofPage($page);
    Person::factory()->count(498)->create(['home_memorial_id' => $page->id]);

    typeSons(childrenOn($page), 'এক', 'দুই')->call('save')->assertHasErrors('relation');

    expect(Person::query()->count())->toBe(499);
});

it('moves someone up and down among those already in the tree', function () {
    $page = familyPage();
    $root = Person::ofPage($page);
    foreach (['ক', 'খ', 'গ'] as $i => $name) {
        linkUp(LinkType::ParentOf, $root, $made[$name] = relativeOn($page, ['name_bn' => $name]))->update(['position' => $i + 1]);
    }

    childrenOn($page)->call('move', $made['গ']->slug, -1)->call('move', $made['ক']->slug, 1)->call('move', $made['ক']->slug, 1)->call('save')->assertHasNoErrors();

    expect(childNames($page))->toBe(['গ', 'খ', 'ক']);
});

it('says nothing about age when the family does not know', function () {
    $page = familyPage();

    typeSons(childrenOn($page)->set('unknownOrder', true), 'এক', 'দুই')->call('save')->assertHasNoErrors();

    expect(FamilyLink::query()->whereNotNull('position')->count())->toBe(0)
        ->and(FamilyLink::query()->count())->toBe(2);
});

it('does not take the order they happen to be listed in for their ages', function () {
    $page = familyPage();
    $root = Person::ofPage($page);
    linkUp(LinkType::ParentOf, $root, relativeOn($page));
    linkUp(LinkType::ParentOf, $root, relativeOn($page));

    childrenOn($page)->assertSet('unknownOrder', true);
});

it('keeps the typed rows when the order does not match the birth years', function () {
    $page = familyPage();
    $screen = typeSons(childrenOn($page), 'এক', 'দুই');
    [$first, $second] = array_keys($screen->get('rows'));

    $screen->set("rows.$first.birth_year", '১৯৬০')->set("rows.$second.birth_year", '১৯৫০')->call('save')->assertHasErrors('order');

    expect(Person::query()->count())->toBe(1);
});

it('opens for the family only', function () {
    $page = Memorial::factory()->create(['owner_id' => User::factory()->create()->id]);
    $root = Person::ofPage($page);
    linkUp(LinkType::ParentOf, $root, relativeOn($page, ['name_bn' => 'কামাল হোসেন', 'is_living' => true]));
    $address = route('memorials.family.children', [$page, 'to' => $root->slug]);

    get($address)->assertRedirect(route('login'));
    actingAs(User::factory()->create())->get($address)->assertNotFound();
    actingAs(memberOf($page))->get($address)->assertOk()->assertSee('কামাল হোসেন');
    config()->set('features.family_tree', false);
    actingAs(memberOf($page))->get($address)->assertNotFound();
});

it('refuses a stranger who calls the screen directly, and a member who has left', function () {
    $page = Memorial::factory()->create(['owner_id' => User::factory()->create()->id]);
    childrenOn($page, user: User::factory()->create())->assertNotFound();

    $member = memberOf($page);
    $screen = typeSons(childrenOn($page, user: $member), 'এক');
    $page->members()->where('user_id', $member->id)->delete();
    $screen->call('save')->assertNotFound();

    expect(Person::query()->count())->toBe(1);
});

it('does not name a child whose own page this viewer may not open', function () {
    $page = familyPage();
    $hidden = familyPage(['name_bn' => 'গোপন মানুষ']);
    linkUp(LinkType::ParentOf, Person::ofPage($page), Person::ofPage($hidden));

    childrenOn($page)->assertDontSee('গোপন মানুষ');
});

it('is one tap away from the children and from the brothers and sisters', function () {
    $page = familyPage();
    $root = Person::ofPage($page);
    $son = relativeOn($page);
    linkUp(LinkType::ParentOf, $root, $son);
    linkUp(LinkType::ParentOf, $root, relativeOn($page));
    $address = route('memorials.family.children', [$page, 'to' => $root->slug]);
    actingAs($page->owner ?? throw new RuntimeException);

    get(route('memorials.family', $page))->assertSee($address);
    get(route('memorials.family', [$page, 'person' => $son->slug]))->assertSee($address);
});
