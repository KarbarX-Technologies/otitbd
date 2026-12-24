<?php

use App\Actions\DeleteUser;
use App\Actions\LeaveFamily;
use App\Actions\TransferMemorial;
use App\Enums\LinkType;
use App\Enums\TransferKind;
use App\Enums\Visibility;
use App\Models\Memorial;
use App\Models\Person;
use App\Models\User;
use App\Support\FamilyTree;
use Illuminate\Support\Facades\DB;

/** @return list<string> the names this viewer sees, in order */
function namesSeen(Memorial $page, ?User $viewer = null): array
{
    return FamilyTree::open($page->refresh(), $viewer)->people->map(fn (Person $person) => $person->name_bn)->sort()->values()->all();
}

function publicPage(string $name = 'মালেক'): Memorial
{
    return Memorial::factory()->create(['owner_id' => User::factory()->create()->id, 'name_bn' => $name]);
}

/**
 * A child of the page's person.
 *
 * @param  array<string, mixed>  $attributes
 */
function childOn(Memorial $page, string $name, array $attributes = []): Person
{
    $child = relativeOn($page, ['name_bn' => $name] + $attributes);
    linkUp(LinkType::ParentOf, Person::ofPage($page), $child);

    return $child;
}

it('shows a stranger the passed away and never the living', function () {
    $page = publicPage();
    childOn($page, 'হাসান');
    childOn($page, 'কামাল', ['is_living' => true]);

    expect(namesSeen($page))->toBe(['মালেক', 'হাসান'])
        ->and(namesSeen($page, User::factory()->create()))->toBe(['মালেক', 'হাসান'])
        ->and(namesSeen($page, User::factory()->create(['is_admin' => true])))->toBe(['মালেক', 'হাসান'])
        ->and(namesSeen($page, $page->owner))->toBe(['কামাল', 'মালেক', 'হাসান'])
        ->and(namesSeen($page, memberOf($page)))->toBe(['কামাল', 'মালেক', 'হাসান']);
});

it('shows someone only waiting to join no more than a stranger', function () {
    $page = publicPage();
    childOn($page, 'কামাল', ['is_living' => true]);

    expect(namesSeen($page, memberOf($page, ['status' => 'pending'])))->toBe(['মালেক']);
});

it('does not show anyone who is reached only through a hidden person', function () {
    $page = publicPage();
    $kamal = childOn($page, 'কামাল', ['is_living' => true]);
    linkUp(LinkType::ParentOf, $kamal, relativeOn($page, ['name_bn' => 'শিশু']));

    expect(namesSeen($page))->toBe(['মালেক'])
        ->and(namesSeen($page, $page->owner))->toBe(['কামাল', 'মালেক', 'শিশু']);
});

it('follows a name when the family corrects living or passed away', function () {
    $page = publicPage();
    $kamal = childOn($page, 'কামাল', ['is_living' => true]);

    $kamal->update(['is_living' => false]);
    expect(namesSeen($page))->toContain('কামাল');

    $kamal->update(['is_living' => true]);
    expect(namesSeen($page))->not->toContain('কামাল');
});

it('hides a relative whose own page is not for everyone, and one who has not consented', function (Closure $change, bool $seen) {
    $page = publicPage();
    $own = publicPage('রাবেয়া');
    childOn($page, 'রাবেয়া', ['memorial_id' => $own->id]);
    $change($own);

    expect(in_array('রাবেয়া', namesSeen($page), true))->toBe($seen)
        ->and(namesSeen($page, $page->owner))->toContain('রাবেয়া');
})->with([
    'public' => [fn (Memorial $own) => null, true],
    'family only' => [fn (Memorial $own) => $own->update(['visibility' => Visibility::Family]), false],
    'link only' => [fn (Memorial $own) => $own->update(['visibility' => Visibility::Link]), false],
    'living, no consent' => [fn (Memorial $own) => $own->update(['is_living' => true]), false],
    'living, consented' => [fn (Memorial $own) => $own->update(['is_living' => true, 'living_consent_at' => now()]), true],
    'the notable switch is off' => [fn (Memorial $own) => $own->update(['notable_field' => 'poet']), false],
]);

it('gives the family the entry of a relative whose page they may not open, without the page', function () {
    $page = publicPage();
    $own = publicPage('পাতার নাম');
    $own->update(['visibility' => Visibility::Family]);
    $entry = childOn($page, 'গাছের নাম', ['memorial_id' => $own->id]);

    $tree = FamilyTree::open($page, $page->owner);
    $seen = $tree->people[$entry->id];
    expect($tree->pageOf($seen))->toBeNull()
        ->and($tree->shown($seen)->name_bn)->toBe('গাছের নাম');

    $tree = FamilyTree::open($page, memberOf($own));
    expect($tree->shown($tree->people[$entry->id])->name_bn)->toBe('পাতার নাম');
});

it('shows a family-only page\'s names to its family alone, even through a public page', function () {
    $public = publicPage();
    $private = familyPage(['owner_id' => $public->owner_id]);
    $root = Person::ofPage($public);
    $name = relativeOn($private, ['name_bn' => 'গোপন']);
    linkUp(LinkType::SpouseOf, $root, $name);

    expect(namesSeen($public))->toBe(['মালেক'])
        ->and(namesSeen($public, $public->owner))->toContain('গোপন');
});

it('does not carry the living of one side to the other', function () {
    $father = publicPage('দাদা');
    $mother = Memorial::factory()->create(['owner_id' => $father->owner_id, 'name_bn' => 'নানা']);
    linkUp(LinkType::SpouseOf, Person::ofPage($father), Person::ofPage($mother));
    childOn($father, 'চাচা', ['is_living' => true]);
    childOn($mother, 'মামা', ['is_living' => true]);
    $fathersSide = memberOf($father);
    $both = memberOf($father);
    $mother->members()->create(['user_id' => $both->id, 'status' => 'active']);

    expect(namesSeen($father, $fathersSide))->toBe(['চাচা', 'দাদা', 'নানা'])
        ->and(namesSeen($mother, $fathersSide))->toBe(['চাচা', 'দাদা', 'নানা'])
        ->and(namesSeen($father, $both))->toBe(['চাচা', 'দাদা', 'নানা', 'মামা']);
});

it('keeps the tree with the page when its owner changes', function () {
    $page = publicPage();
    $kamal = childOn($page, 'কামাল', ['is_living' => true, 'added_by' => $page->owner_id]);
    [$old, $new] = [$page->owner, memberOf($page)];

    app(TransferMemorial::class)->handle($page, $new, TransferKind::Owner, $old);
    $kamal->refresh();

    expect(namesSeen($page, $new))->toContain('কামাল')
        ->and($new->can('remove', $kamal))->toBeTrue()
        ->and($old->fresh()?->can('remove', $kamal))->toBeTrue();
});

it('keeps an account\'s people for the family once the account is gone, or the member has left', function () {
    $page = publicPage();
    $leaver = memberOf($page);
    $kamal = childOn($page, 'কামাল', ['is_living' => true, 'added_by' => $leaver->id]);

    app(LeaveFamily::class)->handle($page->members()->firstOrFail(), takeAway: true);
    expect(namesSeen($page, $leaver))->not->toContain('কামাল')
        ->and($leaver->can('view', $kamal))->toBeFalse()
        ->and($leaver->can('update', $kamal))->toBeFalse();

    app(DeleteUser::class)->handle($leaver);
    expect(namesSeen($page, $page->owner))->toContain('কামাল');
});

it('lets each person change only what is theirs to change', function () {
    $page = publicPage();
    [$owner, $adder, $other, $self] = [$page->owner, memberOf($page), memberOf($page), memberOf($page)];
    $stranger = User::factory()->create(['is_admin' => true]);
    $kamal = childOn($page, 'কামাল', ['is_living' => true, 'added_by' => $adder->id, 'user_id' => $self->id]);
    $may = fn (string $what): array => array_map(fn (?User $user) => $user?->can($what, $kamal), [$owner, $adder, $other, $self, $stranger]);

    expect($may('view'))->toBe([true, true, true, true, false])
        ->and($may('update'))->toBe([true, true, false, true, false])
        ->and($may('remove'))->toBe([true, true, false, true, false])
        // Marking someone with an account as passed away would show their name to everyone.
        ->and($may('updateFacts'))->toBe([true, false, false, false, false])
        ->and($may('claim'))->toBe([false, false, false, false, false]);

    $kamal->update(['user_id' => null]);
    $kamal->refresh();
    expect($may('claim'))->toBe([true, true, true, true, false])
        ->and($may('invite'))->toBe([true, true, true, true, false])
        ->and($may('updateFacts'))->toBe([true, true, false, false, false])
        ->and($may('makePage'))->toBe([false, false, false, false, false]);

    relativeOn($page, ['is_living' => true, 'user_id' => $other->id]);
    expect($other->can('claim', $kamal))->toBeFalse();
});

it('never removes the person a page is about from their own tree', function () {
    $page = publicPage();

    expect($page->owner?->can('remove', Person::ofPage($page)))->toBeFalse();
});

it('starts a tree only on a page someone looks after', function () {
    $own = Memorial::factory()->familyOnly()->living()->create();
    $own->update(['owner_id' => User::factory()->create()->id]);
    $own->update(['subject_user_id' => $own->owner_id]);
    $page = publicPage();
    $member = memberOf($page);

    expect($own->refresh()->owner?->can('growTree', $own))->toBeTrue()
        ->and($member->can('growTree', $page))->toBeTrue()
        ->and(User::factory()->create()->can('growTree', $page))->toBeFalse();

    $page->update(['owner_id' => null]);
    expect($member->can('growTree', $page->refresh()))->toBeFalse();
});

it('knows parents, children, siblings and partners', function () {
    $page = publicPage();
    $root = Person::ofPage($page);
    [$mother, $father] = [relativeOn($page, ['name_bn' => 'মা', 'gender' => 'female']), relativeOn($page, ['name_bn' => 'বাবা'])];
    $brother = relativeOn($page, ['name_bn' => 'ভাই']);
    $wife = relativeOn($page, ['name_bn' => 'স্ত্রী', 'gender' => 'female']);
    foreach ([$root, $brother] as $child) {
        linkUp(LinkType::ParentOf, $mother, $child);
        linkUp(LinkType::ParentOf, $father, $child);
    }
    linkUp(LinkType::SpouseOf, $root, $wife);
    childOn($page, 'ছোট', ['birth_year' => 1980]);
    childOn($page, 'বড়', ['birth_year' => 1970]);
    childOn($page, 'অজানা');

    $tree = FamilyTree::open($page, null);
    $names = fn ($people): array => $people->pluck('name_bn')->all();
    expect($names($tree->parentsOf($root)))->toBe(['বাবা', 'মা'])
        ->and($names($tree->childrenOf($root)))->toBe(['বড়', 'ছোট', 'অজানা'])
        ->and($names($tree->siblingsOf($root)))->toBe(['ভাই'])
        ->and($names($tree->partnersOf($root)))->toBe(['স্ত্রী'])
        ->and($names($tree->partnersOf($father)))->toBe(['মা'])
        ->and($tree->areSpouses($father, $mother))->toBeFalse()
        ->and($tree->areSpouses($wife, $root))->toBeTrue();
});

it('opens a page of 500 people in under 20 queries', function () {
    $page = publicPage();
    $root = Person::ofPage($page);
    $rows = Person::factory()->count(499)->make(['home_memorial_id' => $page->id])
        ->map(fn (Person $person, int $i) => $person->getAttributes() + ['slug' => sprintf('slug%022d', $i), 'created_at' => now(), 'updated_at' => now()]);
    Person::query()->insert($rows->all());
    DB::table('family_links')->insert(Person::query()->whereKeyNot($root->id)->pluck('id')
        ->map(fn (int $id) => ['type' => 'parent_of', 'from_person_id' => $root->id, 'to_person_id' => $id, 'approved_at' => now()])->all());
    DB::enableQueryLog();

    expect(FamilyTree::open($page, null)->people)->toHaveCount(500)
        ->and(count(DB::getQueryLog()))->toBeLessThan(20);
});
