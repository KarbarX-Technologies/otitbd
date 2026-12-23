<?php

use App\Actions\AcceptPageOffer;
use App\Enums\TransferStatus;
use App\Livewire\HandOver;
use App\Models\Memorial;
use App\Models\MemorialTransfer;
use App\Models\User;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\travel;

/** An offer waiting on a page, made by its owner. */
function offerOn(Memorial $page, User $to): MemorialTransfer
{
    return MemorialTransfer::factory()->for($page)->create(['from_user_id' => $page->owner_id, 'to_user_id' => $to->id]);
}

it('offers the page to a phone number and moves nothing yet', function () {
    $page = familyPage();
    actingAs($page->owner);

    Livewire::test(HandOver::class, ['memorial' => $page])
        ->set('choice', 'phone')->set('phone', '০১৭১২৩৪৫৬৭৮')
        ->call('next')->assertHasNoErrors()->assertSet('confirming', true)
        ->call('send')->assertSee(__('family.hand_still_yours'));

    expect(MemorialTransfer::sole()->to_phone)->toBe('+8801712345678')
        ->and(MemorialTransfer::sole()->to_user_id)->toBeNull()
        ->and($page->fresh()?->owner_id)->toBe($page->owner_id);
});

it('says the same whether or not the number has an account', function () {
    User::factory()->create(['phone' => '+8801712345678', 'name' => 'গোপন নাম']);
    $page = familyPage();
    actingAs($page->owner);

    Livewire::test(HandOver::class, ['memorial' => $page])
        ->set('choice', 'phone')->set('phone', '01712345678')->call('next')->call('send')
        ->assertHasNoErrors()->assertDontSee('গোপন নাম')->assertSee('০১৭১২৩৪৫৬৭৮');
});

it('offers the page to a member of this page only', function () {
    $page = familyPage();
    $member = memberOf($page);
    $stranger = memberOf(familyPage());
    actingAs($page->owner);

    Livewire::test(HandOver::class, ['memorial' => $page])->set('choice', (string) $stranger->id)->call('next')->assertHasErrors('choice');
    Livewire::test(HandOver::class, ['memorial' => $page])->set('choice', (string) $member->id)->call('next')->call('send');

    expect(MemorialTransfer::sole()->to_user_id)->toBe($member->id);
});

it('refuses a bad number and the owner\'s own', function () {
    $page = familyPage();
    actingAs($page->owner);

    foreach (['12345', (string) $page->owner?->phone] as $typed) {
        Livewire::test(HandOver::class, ['memorial' => $page])->set('choice', 'phone')->set('phone', $typed)->call('next')->assertHasErrors('phone');
    }
});

it('keeps one offer at a time, and lets the owner take it back', function () {
    $page = familyPage();
    offerOn($page, memberOf($page));
    actingAs($page->owner);

    Livewire::test(HandOver::class, ['memorial' => $page])->set('choice', 'phone')->set('phone', '01712345678')->call('send');
    expect(MemorialTransfer::query()->count())->toBe(1);

    Livewire::test(HandOver::class, ['memorial' => $page])->call('cancel');
    expect(MemorialTransfer::sole()->status)->toBe(TransferStatus::Cancelled);
});

it('shows the offer under my pages and moves the page on yes', function () {
    $page = familyPage(['name_bn' => 'আব্দুল মালেক']);
    $old = $page->owner;
    $new = User::factory()->create(['phone' => '+8801712345678']);
    $offer = MemorialTransfer::factory()->for($page)->create(['from_user_id' => $old?->id, 'to_phone' => '+8801712345678']);
    actingAs($new);

    get(route('my.memorials'))->assertSee('আব্দুল মালেক')->assertSee(__('family.offer_accept'));
    post(route('offers.accept', $offer))->assertRedirect(route('my.memorials'));

    expect($page->fresh()?->owner_id)->toBe($new->id)
        ->and($page->members()->active()->pluck('user_id')->all())->toBe([$old?->id])
        ->and($offer->fresh()?->to_phone)->toBeNull();
});

it('leaves the page alone on no', function () {
    $page = familyPage();
    $member = memberOf($page);
    $offer = offerOn($page, $member);
    actingAs($member);

    post(route('offers.decline', $offer))->assertRedirect(route('my.memorials'));

    expect($offer->fresh()?->status)->toBe(TransferStatus::Declined)->and($page->fresh()?->owner_id)->toBe($page->owner_id);
});

it('can be accepted only by the chosen person, with a confirmed number', function () {
    $page = familyPage();
    $offer = MemorialTransfer::factory()->for($page)->create(['from_user_id' => $page->owner_id, 'to_phone' => '+8801712345678']);

    actingAs(User::factory()->create());
    post(route('offers.accept', $offer))->assertNotFound();
    post(route('offers.decline', $offer))->assertNotFound();
    actingAs(User::factory()->create(['phone' => '+8801712345678', 'phone_verified_at' => null]));
    post(route('offers.accept', $offer))->assertNotFound();

    expect($page->fresh()?->owner_id)->toBe($page->owner_id);
});

it('cannot be accepted once cancelled, expired, already accepted, or after the owner changed', function () {
    $page = familyPage();
    $member = memberOf($page);
    $accept = app(AcceptPageOffer::class);

    $offer = offerOn($page, $member);
    $offer->update(['status' => TransferStatus::Cancelled]);
    expect($accept->handle($offer, $member))->toBeFalse();

    $offer = offerOn($page, $member);
    travel(31)->days();
    expect($accept->handle($offer, $member))->toBeFalse();
    $offer->update(['status' => TransferStatus::Cancelled]);

    $offer = offerOn($page, $member);
    $page->update(['owner_id' => User::factory()->create()->id]);
    expect($accept->handle($offer, $member))->toBeFalse();
    $offer->update(['status' => TransferStatus::Cancelled]);

    $offer = offerOn($page->refresh(), $member);
    expect($accept->handle($offer, $member))->toBeTrue()->and($accept->handle($offer, $member))->toBeFalse();
});

it('allows a new offer after the old one expired', function () {
    $page = familyPage();
    offerOn($page, memberOf($page));
    travel(31)->days();
    actingAs($page->owner);

    Livewire::test(HandOver::class, ['memorial' => $page])->set('choice', 'phone')->set('phone', '01712345678')->call('next')->call('send');

    expect(MemorialTransfer::query()->live()->sole()->to_phone)->toBe('+8801712345678');
});

it('is closed to members, strangers and an own page while alive', function () {
    $page = familyPage();
    actingAs(memberOf($page));
    get(route('memorials.hand-over', $page))->assertNotFound();
    Livewire::test(HandOver::class, ['memorial' => $page])->assertForbidden();

    $me = User::factory()->create();
    $own = Memorial::factory()->living()->familyOnly()->create(['owner_id' => $me->id, 'subject_user_id' => $me->id]);
    actingAs($me);
    get(route('memorials.hand-over', $own))->assertNotFound();
});
