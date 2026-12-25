<?php

use App\Enums\LinkType;
use App\Enums\Visibility;
use App\Models\Memorial;
use App\Models\Person;
use App\Models\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

beforeEach(fn () => config()->set('features.family_tree', true));

function pageWithSon(bool $living): Memorial
{
    $page = Memorial::factory()->create(['owner_id' => User::factory()->create()->id]);
    linkUp(LinkType::ParentOf, Person::ofPage($page), relativeOn($page, ['name_bn' => 'কামাল হোসেন', 'is_living' => $living]));

    return $page;
}

it('leaves the page as it was while the switch is off', function () {
    config()->set('features.family_tree', false);
    $page = pageWithSon(living: false);

    actingAs($page->owner ?? throw new RuntimeException)->get(route('memorials.show', $page))->assertOk()->assertDontSee('family-heading', false);
});

it('leads a visitor to the tree only when there is someone they may see', function () {
    $shown = pageWithSon(living: false);
    $hidden = pageWithSon(living: true);

    get(route('memorials.show', $shown))->assertSee(route('memorials.family.tree', $shown));
    get(route('memorials.show', $hidden))->assertDontSee('family-heading', false)->assertDontSee('কামাল');
    actingAs(memberOf($hidden))->get(route('memorials.show', $hidden))->assertSee(route('memorials.family.tree', $hidden));
});

it('offers the family to start a tree, and never on a page with no owner', function () {
    $page = familyPage();
    actingAs($page->owner ?? throw new RuntimeException)->get(route('memorials.show', $page))->assertSee(__('tree.section_start'));

    get(route('memorials.show', Memorial::factory()->notable()->create(['notable_field' => null])))->assertDontSee('family-heading', false);
});

it('keeps the secret key in the address of a page opened by its link', function () {
    $page = pageWithSon(living: false);
    $page->update(['visibility' => Visibility::Link]);

    get(route('memorials.show', [$page, 'key' => $page->link_token]))->assertSee(route('memorials.family.tree', [$page, 'key' => $page->link_token]));
});

it('tells an admin how many names go with a page', function () {
    $page = pageWithSon(living: true);

    actingAs(User::factory()->create(['is_admin' => true]))->get(route('admin.memorials.edit', $page))->assertOk()
        ->assertSee('আরও ১ জনের নামও')->assertDontSee('কামাল');
});

it('lets the family start with a parent, a spouse or a child straight from the page', function () {
    $page = familyPage();

    $shown = actingAs($page->owner ?? throw new RuntimeException)->get(route('memorials.show', $page));
    foreach (['father', 'mother', 'wife', 'husband'] as $relation) {
        $shown->assertSee(route('memorials.family.add', [$page, 'as' => $relation]));
    }
});

it('shows the way to the tree near the top of the page, to the family only', function () {
    $page = pageWithSon(living: false);

    get(route('memorials.show', $page))->assertDontSee('id="tree-link"', false);
    actingAs(memberOf($page))->get(route('memorials.show', $page))->assertSee('id="tree-link"', false);
});

it('leads from the edit page to the tree', function () {
    $page = familyPage();
    $owner = $page->owner ?? throw new RuntimeException;

    actingAs($owner)->get(route('memorials.edit', $page))->assertSee(route('memorials.family.tree', $page));
    config()->set('features.family_tree', false);
    actingAs($owner)->get(route('memorials.edit', $page))->assertDontSee(route('memorials.family.tree', $page));
});
