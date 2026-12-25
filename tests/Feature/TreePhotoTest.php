<?php

use App\Enums\Audience;
use App\Enums\LinkType;
use App\Enums\MediaStatus;
use App\Models\Media;
use App\Models\Memorial;
use App\Models\Person;
use App\Models\User;
use App\Support\FamilyTree;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

beforeEach(fn () => config()->set('features.family_tree', true));

/**
 * A page with a father in its tree who has a page of his own, with a portrait.
 *
 * @return array{Memorial, Person, Memorial, Media}
 */
function fatherWithPortrait(string $visibility): array
{
    $page = Memorial::factory()->for(User::factory(), 'owner')->create();
    $own = Memorial::factory()->for(User::factory(), 'owner')->create(['visibility' => $visibility]);
    $father = relativeOn($page, ['memorial_id' => $own->id, 'is_living' => false]);
    linkUp(LinkType::ParentOf, $father, Person::ofPage($page));

    return [$page, $father, $own, Media::factory()->create(['memorial_id' => $own->id])];
}

it('shows the portrait of someone\'s page in place of the letter on every tree page', function () {
    [$page, $father, , $photo] = fatherWithPortrait('public');
    $src = 'src="'.$photo->thumbUrl().'"';

    foreach (['memorials.family', 'memorials.family.tree', 'memorials.family.both'] as $route) {
        get(route($route, $page))->assertOk()->assertSee($src, false);
    }
    actingAs($page->owner ?? throw new RuntimeException('no owner'));
    get(route('people.show', $father))->assertOk()->assertSee($src, false);
});

it('keeps the letter when the page has no photo', function () {
    $page = Memorial::factory()->create();
    $root = Person::ofPage($page);

    expect(FamilyTree::open($page, null)->photoOf($root))->toBeNull();
});

it('never gives a photo that is not for everyone, or is not ready', function (array $state) {
    $page = Memorial::factory()->create();
    $root = Person::ofPage($page);
    Media::factory()->create(['memorial_id' => $page->id, ...$state]);

    expect(FamilyTree::open($page, null)->photoOf($root))->toBeNull();
})->with([
    'waiting for the owner' => [['audience' => Audience::Waiting]],
    'for the family' => [['audience' => Audience::Family]],
    'still being made' => [['status' => MediaStatus::Processing]],
]);

it('never gives the portrait of a page the viewer may not open', function (string $visibility) {
    [$page, $father, $own, $photo] = fatherWithPortrait($visibility);

    // The page's own family still sees him by name, and a guest does not see him at all.
    expect(FamilyTree::open($page, $page->owner)->photoOf($father->fresh()))->toBeNull()
        ->and(FamilyTree::open($page, null)->photoOf($father->fresh()))->toBeNull()
        ->and(FamilyTree::open($page, $own->owner)->photoOf($father->fresh()))->toBe($photo->thumbUrl());
    get(route('memorials.family.tree', $page))->assertDontSee((string) $photo->thumbUrl(), false);
})->with(['family', 'link']);
