<?php

use App\Enums\Gender;
use App\Enums\LinkType;
use App\Livewire\FamilyManager;
use App\Livewire\MemorialEditor;
use App\Models\FamilyLink;
use App\Models\Memorial;
use App\Models\MemorialInvite;
use App\Models\Person;
use App\Models\User;
use App\Support\FamilyTree;
use Illuminate\Support\Facades\Auth;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;

beforeEach(fn () => config()->set('features.family_tree', true));

/** @return array{0: Memorial, 1: User, 2: Person} a page, its owner, and a living son of its person */
function withSon(): array
{
    $page = familyPage();
    $son = relativeOn($page, ['name_bn' => 'কামাল', 'is_living' => true]);
    linkUp(LinkType::ParentOf, Person::ofPage($page), $son);

    return [$page, $page->owner ?? throw new RuntimeException('no owner'), $son];
}

it('does not exist for anyone outside the family, whatever they try', function () {
    [$page, , $son] = withSon();
    foreach ([User::factory()->create(), User::factory()->create(['is_admin' => true]), memberOf($page, ['status' => 'pending'])] as $user) {
        actingAs($user)->get(route('people.show', $son))->assertNotFound();
        actingAs($user)->get(route('people.edit', $son))->assertNotFound();
        actingAs($user)->put(route('people.update', $son), ['name_bn' => 'অন্য', 'living' => 'no'])->assertNotFound();
        actingAs($user)->delete(route('people.destroy', $son))->assertNotFound();
        actingAs($user)->post(route('people.claim', $son))->assertNotFound();
        actingAs($user)->post(route('people.invite', $son))->assertNotFound();
        actingAs($user)->post(route('people.connect', $son))->assertNotFound();
    }
    expect($son->refresh()->only('name_bn', 'is_living', 'user_id'))->toBe(['name_bn' => 'কামাল', 'is_living' => true, 'user_id' => null])
        ->and(MemorialInvite::query()->count())->toBe(0);
});

it('does not exist while the switch is off', function () {
    [, $owner, $son] = withSon();
    config()->set('features.family_tree', false);

    actingAs($owner)->get(route('people.show', $son))->assertNotFound();
});

it('lets the owner and whoever added someone correct them, and no other member', function () {
    [$page, $owner, $son] = withSon();
    $adder = memberOf($page);
    $son->update(['added_by' => $adder->id]);
    $form = ['name_bn' => 'কামাল হোসেন', 'living' => 'no', 'death_year' => '২০২০', 'gender' => 'male'];

    actingAs(memberOf($page))->get(route('people.show', $son))->assertOk()->assertDontSee(__('tree.remove'));
    actingAs(memberOf($page))->put(route('people.update', $son), $form)->assertNotFound();
    actingAs($adder)->put(route('people.update', $son), $form)->assertRedirect(route('people.show', $son));
    expect($son->refresh()->only('name_bn', 'is_living', 'death_year'))->toBe(['name_bn' => 'কামাল হোসেন', 'is_living' => false, 'death_year' => 2020]);

    actingAs($owner)->put(route('people.update', $son), ['name_bn' => 'কামাল', 'living' => 'yes'])->assertSessionHasNoErrors();
    expect($son->refresh()->is_living)->toBeTrue();
});

it('lets the person themselves correct their name but not whether they are living', function () {
    [$page, , $son] = withSon();
    $self = memberOf($page);
    $son->update(['user_id' => $self->id]);

    actingAs($self)->get(route('people.edit', $son))->assertOk()->assertDontSee('name="living"', false);
    actingAs($self)->put(route('people.update', $son), ['name_bn' => 'কামাল হোসেন', 'living' => 'no'])->assertSessionHasNoErrors();

    expect($son->refresh()->only('name_bn', 'is_living'))->toBe(['name_bn' => 'কামাল হোসেন', 'is_living' => true]);
});

it('changes only the gender of someone who has a page', function () {
    [$page, $owner] = withSon();
    $root = Person::ofPage($page);

    actingAs($owner)->put(route('people.update', $root), ['name_bn' => 'অন্য নাম', 'living' => 'yes', 'gender' => 'male'])->assertSessionHasNoErrors();

    expect($root->refresh()->only('name_bn', 'is_living', 'gender'))->toBe(['name_bn' => $page->name_bn, 'is_living' => false, 'gender' => Gender::Male]);
});

it('removes a name with its links and leaves the people around it', function () {
    [$page, $owner, $son] = withSon();
    $mother = relativeOn($page);
    linkUp(LinkType::SpouseOf, Person::ofPage($page), $mother);
    linkUp(LinkType::ParentOf, $mother, $son);

    actingAs($owner)->get(route('people.show', $mother))->assertSee('২ জনের');
    actingAs($owner)->delete(route('people.destroy', $mother))->assertRedirect(route('memorials.family', $page));

    expect(Person::query()->whereKey($mother->id)->exists())->toBeFalse()
        ->and(Person::query()->whereKey($son->id)->exists())->toBeTrue()
        ->and(FamilyLink::query()->count())->toBe(1);
    actingAs($owner)->delete(route('people.destroy', Person::ofPage($page)))->assertNotFound();
});

it('leaves a place without a name when others would be lost behind it', function (bool $hasPage) {
    [$page, $owner, $son] = withSon();
    $self = memberOf($page);
    $own = $hasPage ? familyPage(['name_bn' => 'কামাল']) : null;
    $son->update(['user_id' => $self->id, 'memorial_id' => $own?->id, 'gender' => Gender::Male, 'birth_year' => 1970, 'name_en' => 'Kamal']);
    $grandson = relativeOn($page, ['name_bn' => 'রাফি']);
    linkUp(LinkType::ParentOf, $son, $grandson);

    actingAs($self)->get(route('people.show', $son))->assertSee(__('tree.remove_keeps_place'), false)->assertDontSee('২ জনের');
    actingAs($self)->delete(route('people.destroy', $son))->assertRedirect();

    $tree = FamilyTree::open($page, $owner);
    $place = $tree->parentsOf($grandson)->sole();
    expect($tree->people->has($grandson->id))->toBeTrue()
        ->and($tree->people->has($son->id))->toBeFalse()
        ->and($place->only('name_bn', 'name_en', 'user_id', 'memorial_id', 'birth_year', 'is_living', 'gender'))
        ->toBe(['name_bn' => 'নাম নেই', 'name_en' => 'No name', 'user_id' => null, 'memorial_id' => null, 'birth_year' => null, 'is_living' => true, 'gender' => Gender::Male])
        ->and(Person::query()->whereKey($son->id)->exists())->toBe($hasPage);
    actingAs($owner)->get(route('memorials.family', $page))->assertDontSee('কামাল');

    // Once nobody stands behind it, the place itself goes.
    actingAs($owner)->delete(route('people.destroy', $grandson));
    actingAs($owner)->delete(route('people.destroy', $place));
    expect(Person::query()->whereKey($place->id)->exists())->toBeFalse();
})->with(['only a name' => false, 'with a page' => true]);

it('takes someone with a page out of the tree and leaves the page and its own names', function () {
    [$page, $owner, $son] = withSon();
    $own = familyPage();
    $son->update(['memorial_id' => $own->id]);
    $addedThere = relativeOn($own);
    linkUp(LinkType::ParentOf, $son, $addedThere);

    actingAs($owner)->delete(route('people.destroy', $son))->assertRedirect();

    expect($son->refresh()->home_memorial_id)->toBe($own->id)
        ->and(Memorial::query()->whereKey($own->id)->exists())->toBeTrue()
        ->and(FamilyLink::query()->sole()->to_person_id)->toBe($addedThere->id);
});

it('marks an entry as yours once, and lets you take it back', function () {
    [$page, $owner, $son] = withSon();
    $member = memberOf($page);
    $brother = relativeOn($page, ['is_living' => true]);

    actingAs($member)->post(route('people.claim', $son))->assertRedirect();
    expect($son->refresh()->user_id)->toBe($member->id);
    actingAs($member)->post(route('people.claim', $brother))->assertNotFound();
    actingAs($owner)->post(route('people.claim', $son))->assertNotFound();

    actingAs($member)->delete(route('people.unclaim', $son))->assertRedirect();
    expect($son->refresh()->user_id)->toBeNull();
    actingAs($member)->post(route('people.claim', $son));
    actingAs(memberOf($page))->delete(route('people.unclaim', $son))->assertNotFound();
    actingAs($owner)->delete(route('people.unclaim', $son))->assertRedirect();
    expect($son->refresh()->user_id)->toBeNull();
});

it('makes the entry theirs only after the family says yes to the person invited as it', function () {
    [$page, $owner, $son] = withSon();
    actingAs($owner)->post(route('people.invite', $son))->assertRedirect(route('people.show', $son));
    $url = (string) session('invite_url');
    $kamal = User::factory()->create();

    actingAs($kamal)->get($url)->assertOk()->assertDontSee('কামাল');
    actingAs($kamal)->post($url, ['name' => 'কামাল', 'relation' => 'ছেলে'])->assertRedirect();
    expect($son->refresh()->user_id)->toBeNull();

    Auth::login($owner);
    Livewire::test(FamilyManager::class, ['memorial' => $page])->call('confirm', $page->members()->sole()->id);
    expect($son->refresh()->user_id)->toBe($kamal->id);
});

it('makes a page for a name, with its years, and joins the two', function () {
    [$page] = withSon();
    $name = relativeOn($page, ['name_bn' => 'রহিম উদ্দিন', 'birth_year' => 1898, 'birth_about' => true]);
    $member = memberOf($page);

    actingAs($member)->get(route('memorials.create', ['person' => $name->slug]))->assertOk();
    Livewire::test(MemorialEditor::class, ['person' => $name])
        ->assertSet('nameBn', 'রহিম উদ্দিন')->assertSet('birthPrecision', 'about')->assertSet('birthValue', '1898')
        ->call('save')->assertHasNoErrors();

    $made = $name->refresh()->memorial;
    expect($made?->owner_id)->toBe($member->id)
        ->and($name->home_memorial_id)->toBe($page->id);
});

it('makes no page for the living, or by a stranger', function () {
    [$page, $owner, $son] = withSon();
    $name = relativeOn($page);

    actingAs($owner)->get(route('memorials.create', ['person' => $son->slug]))->assertNotFound();
    actingAs(User::factory()->create())->get(route('memorials.create', ['person' => $name->slug]))->assertNotFound();
    Livewire::test(MemorialEditor::class, ['person' => $name])->assertForbidden();
});

it('connects a page the owner already has, and never one with a tree or someone else\'s', function () {
    [$page, $owner] = withSon();
    $name = relativeOn($page, ['name_bn' => 'রহিম']);
    $free = familyPage(['owner_id' => $owner->id, 'name_bn' => 'রহিম উদ্দিন']);
    Person::ofPage($free);
    $grown = familyPage(['owner_id' => $owner->id, 'name_bn' => 'বড় গাছ']);
    linkUp(LinkType::ParentOf, relativeOn($grown), Person::ofPage($grown));
    $theirs = familyPage(['name_bn' => 'অন্যের পাতা']);

    actingAs($owner)->get(route('people.show', $name))->assertSee('রহিম উদ্দিন')->assertDontSee('বড় গাছ')->assertDontSee('অন্যের পাতা');
    foreach ([$grown, $theirs, $page] as $refused) {
        actingAs($owner)->post(route('people.connect', $name), ['page' => $refused->slug])->assertSessionHasErrors('page');
    }
    actingAs($owner)->post(route('people.connect', $name), ['page' => $free->slug])->assertSessionHasNoErrors();

    expect(Person::query()->where('memorial_id', $free->id)->sole()->is($name))->toBeTrue();
});

it('lets the owner of either page part two joined trees, also after one has moved', function () {
    [$page, $owner] = withSon();
    $other = familyPage(['owner_id' => $owner->id, 'name_bn' => 'গোপন পাতা']);
    $link = linkUp(LinkType::SpouseOf, $root = Person::ofPage($page), Person::ofPage($other));
    $other->update(['owner_id' => User::factory()->create()->id]);

    actingAs(memberOf($page))->delete(route('people.unlink', [$root, $link]))->assertNotFound();
    actingAs($owner)->get(route('people.show', $root))->assertSee(__('tree.another_page'))->assertDontSee('গোপন পাতা');
    actingAs($owner)->delete(route('people.unlink', [$root, $link]))->assertRedirect();

    expect(FamilyLink::query()->whereKey($link->id)->exists())->toBeFalse();
});
