<?php

use App\Actions\DeleteUser;
use App\Actions\RemovePerson;
use App\Enums\LinkType;
use App\Models\Memorial;
use App\Models\MemorialMember;
use App\Models\Occasion;
use App\Models\OccasionGuest;
use App\Models\Person;
use App\Models\User;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\delete;
use function Pest\Laravel\get;
use function Pest\Laravel\put;

beforeEach(fn () => config()->set('features.family_tree', true));

/**
 * A page whose person has a living child, and an occasion made by its owner.
 *
 * @return array{0: Memorial, 1: Person, 2: Occasion}
 */
function weddingList(): array
{
    $page = familyPage(['name_bn' => 'কামাল আহমেদ']);
    $child = livingChild($page);

    return [$page, $child, Occasion::factory()->create(['user_id' => $page->owner_id, 'memorial_id' => $page->id, 'name' => 'বোনের বিয়ে'])];
}

/** @param  array<string, mixed>  $attributes */
function livingChild(Memorial $page, array $attributes = []): Person
{
    $child = relativeOn($page, $attributes + ['is_living' => true, 'name_bn' => 'নমুনা সন্তান']);
    linkUp(LinkType::ParentOf, Person::ofPage($page), $child);

    return $child;
}

it('makes an occasion and goes on to the tree to pick guests', function () {
    $page = familyPage();
    $user = memberOf($page);

    $response = actingAs($user)->post(route('occasions.store'), ['page' => $page->slug, 'name' => ' বোনের বিয়ে ', 'held_on' => '2027-02-12', 'note' => 'বৌভাত আলাদা']);

    $occasion = Occasion::query()->sole();
    $response->assertRedirect(route('memorials.family.both', [$page, 'list' => $occasion->slug]));
    expect($occasion->only('user_id', 'memorial_id', 'name', 'note'))->toBe(['user_id' => $user->id, 'memorial_id' => $page->id, 'name' => 'বোনের বিয়ে', 'note' => 'বৌভাত আলাদা'])
        ->and($occasion->held_on?->toDateString())->toBe('2027-02-12');
});

it('refuses an occasion without a name, with a bad date or in the tree of another family', function () {
    $page = familyPage();
    actingAs($page->owner)->post(route('occasions.store'), ['page' => $page->slug, 'name' => ' ', 'held_on' => '2027-02-31'])->assertSessionHasErrors(['name', 'held_on']);
    actingAs($page->owner)->post(route('occasions.store'), ['page' => $page->slug, 'name' => str_repeat('ক', 121), 'note' => str_repeat('ক', 501)])->assertSessionHasErrors(['name', 'note']);
    actingAs(User::factory()->create())->post(route('occasions.store'), ['page' => $page->slug, 'name' => 'বিয়ে'])->assertNotFound();

    expect(Occasion::query()->count())->toBe(0);
});

it('holds at most 50 occasions a person', function () {
    $page = familyPage();
    Occasion::factory()->count(Occasion::MAX_PER_USER)->create(['user_id' => $page->owner_id, 'memorial_id' => $page->id]);

    actingAs($page->owner)->post(route('occasions.store'), ['page' => $page->slug, 'name' => 'আরেকটি'])->assertSessionHasErrors('name');
    expect(Occasion::query()->count())->toBe(50);
});

it('does not exist for anyone but the person who made it', function (Closure $viewer) {
    [$page, $child, $occasion] = weddingList();
    // Made by a member, so the page's owner is one of the others.
    $occasion->update(['user_id' => memberOf($page)->id]);
    actingAs($viewer($page));

    get(route('occasions.show', $occasion))->assertNotFound();
    get(route('occasions.edit', $occasion))->assertNotFound();
    get(route('memorials.family.both', [$page, 'list' => $occasion->slug]))->assertNotFound();
    put(route('occasions.update', $occasion), ['name' => 'অন্য'])->assertNotFound();
    put(route('occasions.guests.add', [$occasion, $child]))->assertNotFound();
    delete(route('occasions.guests.remove', [$occasion, $child]))->assertNotFound();
    delete(route('occasions.destroy', $occasion))->assertNotFound();
    get(route('occasions.index'))->assertOk()->assertDontSeeText('বোনের বিয়ে');

    expect($occasion->refresh()->name)->toBe('বোনের বিয়ে')->and($occasion->guests()->count())->toBe(0);
})->with([
    "the page's owner" => [fn (Memorial $page) => $page->owner],
    'another member' => [fn (Memorial $page) => memberOf($page)],
    'an admin' => [fn () => User::factory()->create(['is_admin' => true])],
    'a stranger' => [fn () => User::factory()->create()],
]);

it('asks a guest to sign in, and is not there while the tree is off', function () {
    [, , $occasion] = weddingList();
    get(route('occasions.index'))->assertRedirect(route('login'));
    get(route('occasions.show', $occasion))->assertRedirect(route('login'));

    config()->set('features.family_tree', false);
    actingAs($occasion->user)->get(route('occasions.index'))->assertNotFound();
});

it('can only be deleted once its maker has left the family', function () {
    [$page, $child, $occasion] = weddingList();
    $member = memberOf($page);
    $occasion->update(['user_id' => $member->id]);
    $occasion->guests()->create(['person_id' => $child->id]);
    MemorialMember::query()->where('user_id', $member->id)->delete();
    actingAs($member);

    get(route('occasions.show', $occasion))->assertNotFound();
    put(route('occasions.guests.add', [$occasion, $child]))->assertNotFound();
    get(route('occasions.index'))->assertOk()->assertSeeText('বোনের বিয়ে')->assertDontSeeText('১ জন অতিথি')->assertDontSee('href="'.route('occasions.show', $occasion), false);
    delete(route('occasions.destroy', $occasion))->assertRedirect(route('occasions.index'));
    expect(Occasion::query()->count())->toBe(0);
});

it('adds a living relative once, shows them with their relation, and takes them off again', function () {
    [, $child, $occasion] = weddingList();
    actingAs($occasion->user);

    put(route('occasions.guests.add', [$occasion, $child]))->assertRedirect();
    put(route('occasions.guests.add', [$occasion, $child]))->assertRedirect();
    expect($occasion->guests()->count())->toBe(1);
    get(route('occasions.show', $occasion))->assertOk()->assertSeeText('নমুনা সন্তান')->assertSeeText('১ জন অতিথি')
        ->assertHeader('Cache-Control', 'no-store, private')->assertSee('content="noindex"', false);

    delete(route('occasions.guests.remove', [$occasion, $child]))->assertRedirect();
    expect($occasion->guests()->count())->toBe(0);
});

it('refuses someone who has passed away and someone of another family', function () {
    [$page, , $occasion] = weddingList();
    $passed = relativeOn($page);
    linkUp(LinkType::ParentOf, Person::ofPage($page), $passed);
    $stranger = livingChild(familyPage());
    // Joined to this tree, and living, but looked after by a family the maker is not in.
    $listed = Memorial::factory()->create(['owner_id' => User::factory()->create()->id]);
    $far = livingChild($listed);
    linkUp(LinkType::SpouseOf, Person::ofPage($page), Person::ofPage($listed));
    actingAs($occasion->user);

    foreach ([$passed, $stranger, $far] as $person) {
        put(route('occasions.guests.add', [$occasion, $person]))->assertNotFound();
    }
    put(route('occasions.guests.add', [$occasion, 'nobody']))->assertNotFound();
    expect(OccasionGuest::query()->count())->toBe(0);
});

it('keeps someone who has passed away since, marked, and drops someone taken out of the tree', function () {
    [$page, $child, $occasion] = weddingList();
    $other = livingChild($page, ['name_bn' => 'আরেক সন্তান']);
    foreach ([$child, $other] as $person) {
        $occasion->guests()->create(['person_id' => $person->id]);
    }
    $child->update(['is_living' => false]);
    app(RemovePerson::class)->handle($other);

    actingAs($occasion->user)->get(route('occasions.show', $occasion))->assertOk()
        ->assertSeeText('নমুনা সন্তান')->assertSeeText('প্রয়াত')->assertDontSeeText('আরেক সন্তান')->assertSeeText('১ জন অতিথি');
});

it('keeps names and notes unreadable in the database', function () {
    [, $child, $occasion] = weddingList();
    $occasion->update(['note' => 'গোপন কথা']);
    $occasion->guests()->create(['person_id' => $child->id, 'note' => 'নিরামিষ খান']);

    $stored = json_encode([DB::table('occasions')->get(), DB::table('occasion_guests')->get()], JSON_UNESCAPED_UNICODE);
    foreach (['বোনের বিয়ে', 'গোপন কথা', 'নিরামিষ খান'] as $text) {
        expect(str_contains((string) $stored, $text))->toBeFalse();
    }
    expect($occasion->refresh()->note)->toBe('গোপন কথা')->and($occasion->guests()->sole()->note)->toBe('নিরামিষ খান');
});

it('goes with the account of its maker', function () {
    [, $child, $occasion] = weddingList();
    $occasion->guests()->create(['person_id' => $child->id]);

    app(DeleteUser::class)->handle($occasion->user);
    expect(Occasion::query()->count())->toBe(0)->and(OccasionGuest::query()->count())->toBe(0);
});

it('changes the name, date and note', function () {
    [, , $occasion] = weddingList();
    actingAs($occasion->user)->get(route('occasions.edit', $occasion))->assertOk()->assertSee('value="বোনের বিয়ে"', false);
    put(route('occasions.update', $occasion), ['name' => 'ভাইয়ের বিয়ে', 'held_on' => '', 'note' => ''])->assertRedirect(route('occasions.show', $occasion));

    expect($occasion->refresh()->only('name', 'held_on', 'note'))->toBe(['name' => 'ভাইয়ের বিয়ে', 'held_on' => null, 'note' => null]);
});

it('puts a tick beside the living only, and keeps the list in every link of the drawing', function () {
    [$page, $child, $occasion] = weddingList();
    $passed = relativeOn($page, ['name_bn' => 'প্রয়াত সন্তান']);
    linkUp(LinkType::ParentOf, Person::ofPage($page), $passed);
    $occasion->guests()->create(['person_id' => $child->id]);
    actingAs($occasion->user);

    $html = (string) get(route('memorials.family.both', [$page, 'list' => $occasion->slug, 'q' => 'সন্তান']))->assertOk()
        ->assertSeeText('বোনের বিয়ে')->assertSeeText('১ জন অতিথি')
        ->assertSee('aria-pressed="true"', false)
        ->assertSee(route('occasions.guests.remove', [$occasion, $child]), false)
        ->assertDontSee(route('occasions.guests.add', [$occasion, $passed]), false)
        ->assertSee('name="list" value="'.$occasion->slug.'"', false)
        ->getContent();
    preg_match_all('/<a href="([^"]+)" data-tree-go/', $html, $links);
    expect($links[1])->not->toBeEmpty();
    foreach ($links[1] as $link) {
        expect($link)->toContain('list='.$occasion->slug);
    }

    get(route('memorials.family.both', $page))->assertOk()->assertDontSee('aria-pressed', false)->assertDontSee('list=', false);
});

it('starts picking from the maker, once they have said who they are', function () {
    [$page, $child, $occasion] = weddingList();
    $child->update(['user_id' => $occasion->user_id]);

    actingAs($occasion->user)->get(route('memorials.family.both', [$page, 'list' => $occasion->slug]))->assertSee('data-chosen="'.$child->slug.'"', false);
    get(route('memorials.family.both', $page))->assertSee('data-chosen="'.Person::ofPage($page)->slug.'"', false);
});

it('does not open a list in the tree of another page', function () {
    [, , $occasion] = weddingList();
    $other = familyPage(['owner_id' => $occasion->user_id]);

    actingAs($occasion->user)->get(route('memorials.family.both', [$other, 'list' => $occasion->slug]))->assertNotFound();
});

it('is reached from the tree by the family, not by a visitor', function () {
    $page = Memorial::factory()->create(['owner_id' => User::factory()->create()->id]);
    linkUp(LinkType::ParentOf, Person::ofPage($page), relativeOn($page));

    get(route('memorials.family', $page))->assertOk()->assertDontSee(route('occasions.index'), false);
    actingAs($page->owner)->get(route('memorials.family', $page))->assertOk()->assertSee(route('occasions.index'), false);
});

it('offers the current tree when creating an occasion from any family view', function () {
    [$page, $child, $occasion] = weddingList();
    familyPage(['owner_id' => $occasion->user_id, 'name_bn' => 'আমিনা']);
    actingAs($occasion->user);
    $create = route('occasions.create', ['page' => $page->slug]);
    foreach (['memorials.family', 'memorials.family.tree', 'memorials.family.both'] as $view) {
        get(route($view, $page))->assertOk()->assertSee($create, false)->assertSeeText(__('occasions.menu'));
    }
    get($create)->assertOk()->assertSee('value="'.$page->slug.'" selected', false);
    get(route('memorials.family.both', [$page, 'list' => $occasion->slug]))->assertDontSee($create, false);
});

it('offers a path to start a tree before the first occasion', function () {
    actingAs(User::factory()->create())->get(route('occasions.index'))->assertOk()
        ->assertSeeText(__('occasions.need_tree'))->assertSee(route('my.family'), false)
        ->assertDontSee(route('occasions.create'), false);
});

it('limits live search to the requested private guest list and returns just the results', function () {
    [$page, $child, $occasion] = weddingList();
    $url = route('memorials.family.both', [$page, 'list' => $occasion->slug, 'q' => 'সন্তান']);
    $headers = ['X-Tree-Search' => 'results'];
    actingAs(memberOf($page))->get($url, $headers)->assertNotFound();
    actingAs($occasion->user)->get($url, $headers)->assertOk()
        ->assertSee('data-tree-found')->assertDontSee('data-bracket')
        ->assertSee(route('occasions.guests.add', [$occasion, $child]), false)
        ->assertSee('list='.$occasion->slug, false);
});
