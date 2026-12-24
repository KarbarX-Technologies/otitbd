<?php

use App\Enums\LinkType;
use App\Models\Memorial;
use App\Models\Person;
use App\Models\User;
use App\Support\FamilyTree;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

beforeEach(fn () => config()->set('features.family_tree', true));

/** A page with a child who has passed away and one who is living. */
function pageToShare(string $visibility): Memorial
{
    $page = Memorial::factory()->create(['owner_id' => User::factory()->create()->id, 'visibility' => $visibility]);
    foreach (['হাসান' => false, 'কামাল' => true] as $name => $isLiving) {
        linkUp(LinkType::ParentOf, Person::ofPage($page), relativeOn($page, ['name_bn' => $name, 'is_living' => $isLiving]));
    }

    return $page->refresh();
}

it('shares a public tree by an address that shows a guest no one living', function () {
    $page = pageToShare('public');
    $url = route('memorials.family.tree', $page);

    foreach (['memorials.family', 'memorials.family.tree'] as $route) {
        actingAs($page->owner)->get(route($route, $page))->assertOk()
            ->assertSee(__('tree.share'))->assertSee('value="'.$url.'"', false)->assertSee(rawurlencode($url), false)
            ->assertSee(__('tree.share_guests'))->assertDontSee($page->link_token);
    }

    auth()->logout();
    get($url)->assertOk()->assertSee('হাসান')->assertDontSee('কামাল')->assertSee('value="'.$url.'"', false)
        ->assertDontSee(__('tree.share_guests'));
});

it('gives the family of a link-only page the address with its key', function () {
    $page = pageToShare('link');
    $url = route('memorials.family.tree', [$page, 'key' => $page->link_token]);

    foreach ([$page->owner, memberOf($page)] as $viewer) {
        actingAs($viewer)->get(route('memorials.family', $page))->assertOk()
            ->assertSee('value="'.$url.'"', false)->assertSee(__('tree.share_link_only'));
    }

    auth()->logout();
    get($url)->assertOk()->assertSee('হাসান')->assertDontSee('কামাল');
    get(route('memorials.family.tree', $page))->assertNotFound();
});

it('gives no address for a family-only page, only the way to invite', function () {
    $page = pageToShare('family');

    foreach ([$page->owner, memberOf($page)] as $viewer) {
        foreach (['memorials.family', 'memorials.family.tree'] as $route) {
            actingAs($viewer)->get(route($route, $page))->assertOk()
                ->assertSee(__('tree.share_family_only'))->assertSee(route('memorials.members', $page))
                ->assertDontSee('wa.me')->assertDontSee($page->link_token);
        }
    }
    expect(FamilyTree::open($page, $page->owner)->shareUrl())->toBeNull();
});

it('does not share the page of someone living', function (string $visibility, bool $isOwn, bool $hasConsent) {
    $page = pageToShare($visibility);
    $page->forceFill([
        'is_living' => true,
        'living_consent_at' => $hasConsent ? now() : null,
        'subject_user_id' => $isOwn ? $page->owner_id : null,
    ])->save();

    expect(FamilyTree::open($page, $page->owner)->shareUrl())->toBeNull();
    $tree = actingAs($page->owner)->get(route('memorials.family', $page))->assertOk()
        ->assertDontSee('wa.me')->assertDontSee($page->link_token);
    // To the tree of one's own page family is invited, one by one.
    $isOwn ? $tree->assertSee(route('memorials.members', $page)) : $tree->assertDontSee(__('tree.share'));
})->with([
    'public, no consent' => ['public', false, false],
    'link, no consent' => ['link', false, false],
    'own page, public' => ['public', true, true],
    'own page, link' => ['link', true, true],
    'own page, family' => ['family', true, false],
]);

it('says why there is no address when a guest would see nobody', function () {
    $page = pageToShare('public');
    Person::query()->where('name_bn', 'হাসান')->update(['is_living' => true]);

    actingAs($page->owner)->get(route('memorials.family', $page))->assertOk()
        ->assertSee(__('tree.share_empty'))->assertDontSee('wa.me');
    auth()->logout();
    get(route('memorials.family.tree', $page))->assertNotFound();
});

it('offers nothing to share while the person is alone in the tree', function () {
    $page = Memorial::factory()->create(['owner_id' => User::factory()->create()->id]);

    actingAs($page->owner)->get(route('memorials.family', $page))->assertOk()->assertDontSee(__('tree.share'));
});

it('opens a page of 500 people for its owner in under 20 queries', function () {
    $page = Memorial::factory()->create(['owner_id' => User::factory()->create()->id]);
    Person::ofPage($page);
    $rows = Person::factory()->count(499)->make(['home_memorial_id' => $page->id])
        ->map(fn (Person $person, int $i) => $person->getAttributes() + ['slug' => sprintf('slug%022d', $i), 'created_at' => now(), 'updated_at' => now()]);
    Person::query()->insert($rows->all());
    $ids = Person::query()->orderBy('id')->pluck('id');
    // Everyone has up to three children.
    DB::table('family_links')->insert($ids->skip(1)->map(fn (int $id, int $i) => [
        'type' => 'parent_of', 'from_person_id' => $ids[intdiv($i - 1, 3)], 'to_person_id' => $id, 'approved_at' => now(),
    ])->values()->all());
    actingAs($page->owner);
    DB::enableQueryLog();

    get(route('memorials.family.tree', $page))->assertOk()->assertSee(__('tree.share'));

    expect(count(DB::getQueryLog()))->toBeLessThan(20);
});
