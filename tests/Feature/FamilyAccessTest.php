<?php

use App\Enums\MemberStatus;
use App\Models\Memorial;
use App\Models\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

it('lets a member open a family-only page, and a link-only page without its key', function () {
    $family = familyPage();
    actingAs(memberOf($family));
    get(route('memorials.show', $family))->assertOk();

    $link = familyPage(['visibility' => 'link']);
    actingAs(memberOf($link));
    get(route('memorials.show', $link))->assertOk();
});

it('keeps out someone waiting or declined', function (MemberStatus $status) {
    $page = familyPage();
    actingAs(memberOf($page, ['status' => $status]));

    get(route('memorials.show', $page))->assertNotFound();
})->with([MemberStatus::Pending, MemberStatus::Declined]);

it('gives a member of one page nothing on another', function () {
    actingAs(memberOf(familyPage()));

    get(route('memorials.show', familyPage()))->assertNotFound();
});

it('does not let a member edit the page', function () {
    $page = familyPage();
    actingAs(memberOf($page));

    get(route('memorials.edit', $page))->assertNotFound();
});

it('gives an admin no way into a family-only page', function () {
    actingAs(User::factory()->create(['is_admin' => true]));

    get(route('memorials.show', familyPage()))->assertNotFound();
});

it('keeps an own page closed to the members of its tree while alive', function () {
    $subject = User::factory()->create();
    $own = Memorial::factory()->living()->familyOnly()->create(['owner_id' => $subject->id, 'subject_user_id' => $subject->id]);
    actingAs(memberOf($own));

    get(route('memorials.show', $own))->assertNotFound();
    get(route('my.memorials'))->assertOk()->assertDontSee(route('memorials.show', $own));
    expect($own->takesMembers())->toBeFalse();
});

it('takes no members on a বরেণ্য page or a page without an owner', function () {
    expect(Memorial::factory()->notable()->create()->takesMembers())->toBeFalse()
        ->and(Memorial::factory()->create()->takesMembers())->toBeFalse()
        ->and(familyPage()->takesMembers())->toBeTrue();
});

it('keeps the page open to its members when the owner\'s account is gone', function () {
    $page = familyPage();
    $member = memberOf($page);
    $page->owner?->delete();

    actingAs($member);
    get(route('memorials.show', $page))->assertOk();
});

it('lists the pages someone has joined under my pages', function () {
    $page = familyPage(['name_bn' => 'আব্দুল মালেক']);
    familyPage(['name_bn' => 'অন্য পরিবার']);
    actingAs(memberOf($page));

    get(route('my.memorials'))->assertOk()->assertSee('আব্দুল মালেক')->assertDontSee('অন্য পরিবার')
        ->assertDontSee(route('memorials.edit', $page));
});
