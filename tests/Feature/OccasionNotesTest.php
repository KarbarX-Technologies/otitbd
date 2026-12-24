<?php

use App\Enums\LinkType;
use App\Models\Memorial;
use App\Models\MemorialMember;
use App\Models\Occasion;
use App\Models\Person;
use App\Models\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\put;

beforeEach(fn () => config()->set('features.family_tree', true));

/**
 * A list with one living guest who has a note and came.
 *
 * @return array{0: Memorial, 1: Person, 2: Occasion}
 */
function listWithNote(): array
{
    $page = familyPage(['name_bn' => 'কামাল আহমেদ']);
    $child = relativeOn($page, ['is_living' => true, 'name_bn' => 'নমুনা সন্তান']);
    linkUp(LinkType::ParentOf, Person::ofPage($page), $child);
    $occasion = Occasion::factory()->create(['user_id' => $page->owner_id, 'memorial_id' => $page->id, 'name' => 'বোনের বিয়ে', 'held_on' => '2025-02-12']);
    $occasion->guests()->create(['person_id' => $child->id, 'note' => 'নিরামিষ খান', 'came' => true]);

    return [$page, $child, $occasion];
}

/** @return array<string, string> the whole tree and the two families, with this person chosen */
function treesAround(Memorial $page, Person $person): array
{
    return [
        'whole' => route('memorials.family.tree', [$page, 'person' => $person->slug]),
        'both' => route('memorials.family.both', [$page, 'person' => $person->slug]),
    ];
}

it('keeps a note about a guest and whether they came', function () {
    [, $child, $occasion] = listWithNote();
    $address = route('occasions.guests.update', [$occasion, $child]);
    actingAs($occasion->user);

    put($address, ['guest_note' => ' হুইলচেয়ার লাগবে '])->assertRedirect(route('occasions.show', $occasion).'#guest-'.$child->slug);
    expect($occasion->guests()->sole()->only('note', 'came'))->toBe(['note' => 'হুইলচেয়ার লাগবে', 'came' => false]);
    get(route('occasions.show', $occasion))->assertOk()->assertSeeText('হুইলচেয়ার লাগবে')->assertSeeText(__('occasions.saved'));

    put($address, ['guest_note' => '', 'came' => '1'])->assertRedirect();
    expect($occasion->guests()->sole()->only('note', 'came'))->toBe(['note' => null, 'came' => true]);
});

it('refuses a note that is too long and gives back what was written', function () {
    [, $child, $occasion] = listWithNote();
    $long = str_repeat('ক', 501);
    actingAs($occasion->user);

    put(route('occasions.guests.update', [$occasion, $child]), ['guest_note' => $long])->assertSessionHasErrors('guest_note')
        ->assertSessionHasInput(['guest_note' => $long, 'guest' => $child->slug]);
    expect($occasion->guests()->sole()->note)->toBe('নিরামিষ খান');
});

it('takes a note from the maker only, and only about a guest on the list', function () {
    [$page, $child, $occasion] = listWithNote();
    $address = route('occasions.guests.update', [$occasion, $child]);
    put($address, ['guest_note' => 'অন্য'])->assertRedirect(route('login'));
    foreach ([memberOf($page), User::factory()->create(['is_admin' => true])] as $other) {
        actingAs($other)->put($address, ['guest_note' => 'অন্য'])->assertNotFound();
    }
    actingAs($occasion->user)->put(route('occasions.guests.update', [$occasion, Person::ofPage($page)]), ['guest_note' => 'অন্য'])->assertNotFound();

    expect($occasion->guests()->sole()->note)->toBe('নিরামিষ খান');
});

it('shows in the tree which lists of the viewer someone is on, newest first', function () {
    [$page, $child, $occasion] = listWithNote();
    $later = Occasion::factory()->create(['user_id' => $page->owner_id, 'memorial_id' => $page->id, 'name' => 'আকিকা', 'held_on' => '2026-03-01']);
    $later->guests()->create(['person_id' => $child->id]);
    actingAs($page->owner);

    foreach (treesAround($page, $child) as $address) {
        get($address)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertSeeTextInOrder(['আপনার ২টি অতিথি তালিকায়', 'আকিকা', '২০২৬', 'বোনের বিয়ে', '২০২৫', 'এসেছিলেন', 'নিরামিষ খান']);
    }
    // Nothing about someone who is on no list.
    foreach (treesAround($page, Person::ofPage($page)) as $address) {
        get($address)->assertOk()->assertDontSeeText('নিরামিষ খান')->assertDontSeeText('অতিথি তালিকায় আছেন');
    }
    // The list being filled is in the bar already.
    get(route('memorials.family.both', [$page, 'person' => $child->slug, 'list' => $later->slug]))->assertOk()
        ->assertSeeText('আপনার ১টি অতিথি তালিকায়')->assertSeeText('নিরামিষ খান');
});

it("never shows another person's lists or notes in the tree", function (Closure $viewer) {
    [$page, $child, $occasion] = listWithNote();
    // Made by a member, so the page's owner is one of the others.
    $occasion->update(['user_id' => memberOf($page)->id]);
    // A page and a person open to all, so that everyone reaches the panel.
    $page->update(['visibility' => 'public']);
    $person = Person::ofPage($page);
    $occasion->guests()->create(['person_id' => $person->id, 'note' => 'গোপন কথা']);
    linkUp(LinkType::ParentOf, relativeOn($page), $person);
    $user = $viewer($page);
    if ($user !== null) {
        actingAs($user);
    }

    foreach (treesAround($page, $person) as $address) {
        get($address)->assertOk()->assertDontSeeText('গোপন কথা')->assertDontSeeText('বোনের বিয়ে')->assertDontSeeText('অতিথি তালিকায় আছেন');
    }
})->with([
    "the page's owner" => [fn (Memorial $page) => $page->owner],
    'another member' => [fn (Memorial $page) => memberOf($page)],
    'an admin' => [fn () => User::factory()->create(['is_admin' => true])],
    'a guest' => [fn () => null],
]);

it('no longer shows a list in the tree once its maker has left that family', function () {
    [$page, , $occasion] = listWithNote();
    $member = memberOf($page);
    $occasion->update(['user_id' => $member->id]);
    $person = $occasion->guests()->sole()->person;
    expect($member->invitationsOf($person))->toHaveCount(1);

    MemorialMember::query()->where('user_id', $member->id)->delete();
    expect($member->invitationsOf($person))->toHaveCount(0);
});

it('asks before a guest with a note is taken off, and only then', function () {
    [$page, , $occasion] = listWithNote();
    $picking = route('memorials.family.both', [$page, 'list' => $occasion->slug]);
    actingAs($occasion->user);
    // As it stands in the page's script: escaped.
    $asks = 'onsubmit="if (! confirm(';

    get($picking)->assertOk()->assertSee($asks, false);
    $occasion->guests()->sole()->update(['note' => null, 'came' => false]);
    get($picking)->assertOk()->assertDontSee($asks, false);
});

it('lets someone who joined only the tree of a living person\'s own page keep a list, with no way to the page', function () {
    $owner = User::factory()->create();
    $page = Memorial::factory()->living()->familyOnly()->create(['owner_id' => $owner->id, 'subject_user_id' => $owner->id]);
    $child = relativeOn($page, ['is_living' => true, 'name_bn' => 'নমুনা সন্তান']);
    linkUp(LinkType::ParentOf, Person::ofPage($page), $child);
    actingAs(memberOf($page))->post(route('occasions.store'), ['page' => $page->slug, 'name' => 'বোনের বিয়ে'])->assertRedirect();
    $occasion = Occasion::query()->sole();

    put(route('occasions.guests.add', [$occasion, $child]))->assertRedirect();
    put(route('occasions.guests.update', [$occasion, $child]), ['guest_note' => 'নিরামিষ খান'])->assertRedirect();
    foreach ([route('occasions.index'), route('occasions.show', $occasion), route('occasions.print', $occasion), ...treesAround($page, $child)] as $address) {
        get($address)->assertOk()->assertDontSee('"'.route('memorials.show', $page).'"', false);
    }
    get(treesAround($page, $child)['whole'])->assertSeeText('নিরামিষ খান');
});
