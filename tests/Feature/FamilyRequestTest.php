<?php

use App\Enums\MemberStatus;
use App\Enums\TransferStatus;
use App\Livewire\FamilyManager;
use App\Models\Media;
use App\Models\Memorial;
use App\Models\MemorialMember;
use App\Models\MemorialTransfer;
use App\Models\User;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\travel;

function askToJoin(Memorial $page): void
{
    post(route('memorials.join.store', $page), ['name' => 'রিনা', 'relation' => 'বোন', 'key' => $page->link_token]);
}

it('offers joining on a public page, and only the owner sees the request', function () {
    $page = familyPage(['visibility' => 'public']);
    $asker = User::factory()->create();
    actingAs($asker);

    get(route('memorials.show', $page))->assertSee(__('family.join_ask'));
    askToJoin($page);

    $row = MemorialMember::sole();
    expect($row->status)->toBe(MemberStatus::Pending)->and($row->invited_by)->toBeNull()->and($page->isFamily($asker))->toBeFalse();

    actingAs(memberOf($page));
    Livewire::test(FamilyManager::class, ['memorial' => $page])->assertDontSee('রিনা')->call('confirm', $row->id)->assertForbidden();
    actingAs($page->owner);
    Livewire::test(FamilyManager::class, ['memorial' => $page])->assertSee('রিনা')->call('confirm', $row->id);
    expect($row->fresh()?->status)->toBe(MemberStatus::Active);
});

it('needs the key on a link-only page and hides a family-only page', function () {
    $link = familyPage(['visibility' => 'link']);
    actingAs(User::factory()->create());

    get(route('memorials.join', $link))->assertNotFound();
    get(route('memorials.join', [$link, 'key' => $link->link_token]))->assertOk();
    get(route('memorials.join', familyPage()))->assertNotFound();
    askToJoin(familyPage());
    expect(MemorialMember::query()->count())->toBe(0);
});

it('does not offer joining on a page that takes no members', function () {
    $page = Memorial::factory()->create();
    actingAs(User::factory()->create());

    get(route('memorials.show', $page))->assertDontSee(__('family.join_ask'));
    get(route('memorials.join', $page))->assertNotFound();
});

it('lets five requests wait and no more', function () {
    actingAs(User::factory()->create());
    foreach (range(1, 6) as $i) {
        askToJoin(familyPage(['visibility' => 'public']));
    }

    expect(MemorialMember::query()->pending()->count())->toBe(5);
});

it('lets a declined person ask again after 30 days', function () {
    $page = familyPage(['visibility' => 'public']);
    $user = memberOf($page, ['status' => MemberStatus::Declined, 'decided_at' => now()]);
    actingAs($user);

    askToJoin($page);
    expect(MemorialMember::sole()->status)->toBe(MemberStatus::Declined);
    travel(31)->days();
    askToJoin($page);
    expect(MemorialMember::sole()->status)->toBe(MemberStatus::Pending);
});

it('lets the owner remove a member, whose photos stay and whose access ends at once', function () {
    $page = familyPage();
    $member = memberOf($page);
    $photo = Media::factory()->for($page)->create(['uploaded_by' => $member->id]);
    $offer = MemorialTransfer::factory()->for($page)->create(['from_user_id' => $page->owner_id, 'to_user_id' => $member->id]);

    actingAs($page->owner);
    Livewire::test(FamilyManager::class, ['memorial' => $page])->call('remove', MemorialMember::sole()->id);

    expect($photo->fresh())->not->toBeNull()->and($offer->fresh()?->status)->toBe(TransferStatus::Cancelled);
    actingAs($member);
    get(route('memorials.show', $page))->assertNotFound();
});

it('ends an offer made to the phone number of someone removed', function () {
    $page = familyPage();
    $member = memberOf($page);
    $offer = MemorialTransfer::factory()->for($page)->create(['from_user_id' => $page->owner_id, 'to_user_id' => null, 'to_phone' => $member->phone]);

    actingAs($page->owner);
    Livewire::test(FamilyManager::class, ['memorial' => $page])->call('remove', MemorialMember::sole()->id);

    expect($offer->fresh()?->status)->toBe(TransferStatus::Cancelled)->and($offer->fresh()?->to_phone)->toBeNull();
});

it('makes someone who was removed wait before asking again', function () {
    $page = familyPage(['visibility' => 'public']);
    $member = memberOf($page);
    actingAs($page->owner);
    Livewire::test(FamilyManager::class, ['memorial' => $page])->call('remove', MemorialMember::sole()->id);

    actingAs($member);
    askToJoin($page);
    expect(MemorialMember::sole()->status)->toBe(MemberStatus::Declined);
});

it('shows someone who already asked that they are waiting', function () {
    $page = familyPage(['visibility' => 'public']);
    actingAs(User::factory()->create());
    askToJoin($page);

    get(route('memorials.join', $page))->assertRedirect(route('family.waiting', MemorialMember::sole()));
});

it('sends a guest to sign in before asking', function () {
    get(route('memorials.join', familyPage(['visibility' => 'public'])))->assertRedirect(route('login'));
});

it('does not let a member remove another', function () {
    $page = familyPage();
    memberOf($page);
    $other = MemorialMember::sole();
    actingAs(memberOf($page));

    Livewire::test(FamilyManager::class, ['memorial' => $page])->call('remove', $other->id)->assertForbidden();
    expect($other->fresh()?->status)->toBe(MemberStatus::Active);
});

it('lets a member leave, keeping or taking what they added', function (bool $takeAway) {
    $page = familyPage();
    $member = memberOf($page);
    $theirs = Media::factory()->for($page)->create(['uploaded_by' => $member->id]);
    $other = Media::factory()->for($page)->create(['uploaded_by' => $page->owner_id]);
    actingAs($member);

    Livewire::test(FamilyManager::class, ['memorial' => $page])->call('leave', $takeAway)->assertRedirect(route('my.memorials'));

    expect($theirs->fresh() === null)->toBe($takeAway)->and($other->fresh())->not->toBeNull()
        ->and(MemorialMember::query()->count())->toBe(0);
    get(route('memorials.show', $page))->assertNotFound();
})->with([true, false]);
