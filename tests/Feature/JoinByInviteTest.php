<?php

use App\Enums\MemberStatus;
use App\Livewire\FamilyManager;
use App\Models\Memorial;
use App\Models\MemorialInvite;
use App\Models\MemorialMember;
use App\Models\User;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\travel;

/** @return array<string, string> */
function joinFields(): array
{
    return ['name' => 'ইমরান চৌধুরী', 'relation' => 'নাতি'];
}

it('stores only a hash of the link\'s secret', function () {
    $page = familyPage();
    $token = MemorialInvite::issue($page, $page->owner);

    expect(MemorialInvite::sole()->token_hash)->toBe(hash('sha256', $token))
        ->and(MemorialInvite::sole()->toJson())->not->toContain($token);
});

it('names nobody in the title, which WhatsApp shows as the preview', function () {
    $page = familyPage(['name_bn' => 'আব্দুল মালেক']);
    $page->owner?->update(['name' => 'নাসরিন আক্তার']);

    $html = get(route('family.join', MemorialInvite::issue($page, $page->owner)))->assertOk()
        ->assertSee('নাসরিন আক্তার')->assertSee('content="noindex"', false)->getContent();

    expect(preg_match('#<head>(.*?)</head>#s', (string) $html, $head))->toBe(1)
        ->and($head[1])->not->toContain('আব্দুল মালেক')
        ->and($head[1])->not->toContain('নাসরিন');
});

it('brings a guest back to the link after they sign in', function () {
    $page = familyPage();
    $url = route('family.join', MemorialInvite::issue($page, $page->owner));

    get($url)->assertSee(route('register.store'))->assertSee(route('login'))->assertSessionHas('url.intended', $url);
});

it('lets nobody in until the inviter or the owner says yes', function () {
    $page = familyPage();
    $inviter = memberOf($page);
    $cousin = User::factory()->create(['phone' => '+8801712345456']);
    $token = MemorialInvite::issue($page, $inviter);

    actingAs($cousin);
    post(route('family.join.store', $token), joinFields())->assertRedirect();
    get(route('memorials.show', $page))->assertNotFound();

    actingAs($inviter);
    $waiting = MemorialMember::query()->pending()->sole();
    Livewire::test(FamilyManager::class, ['memorial' => $page])->assertSee('ইমরান চৌধুরী')->assertSee('৪৫৬')->assertDontSee('০১৭১২৩৪৫৪৫৬')
        ->call('confirm', $waiting->id);

    actingAs($cousin);
    get(route('memorials.show', $page))->assertOk();
});

it('works once', function () {
    $page = familyPage();
    $token = MemorialInvite::issue($page, $page->owner);
    actingAs(User::factory()->create());
    post(route('family.join.store', $token), joinFields());

    actingAs(User::factory()->create());
    get(route('family.join', $token))->assertNotFound()->assertSee(__('family.join_closed_title'));
    post(route('family.join.store', $token), joinFields())->assertNotFound();
    expect(MemorialMember::query()->count())->toBe(1);
});

it('stops after 14 days, when altered, or when the inviter is no longer family', function () {
    $page = familyPage();
    $inviter = memberOf($page);
    $old = MemorialInvite::issue($page, $page->owner);
    get(route('family.join', $old.'x'))->assertNotFound();
    travel(15)->days();
    get(route('family.join', $old))->assertNotFound();

    $token = MemorialInvite::issue($page, $inviter);
    $page->members()->where('user_id', $inviter->id)->update(['status' => MemberStatus::Declined]);
    get(route('family.join', $token))->assertNotFound();
});

it('needs a name and a relation, and takes one written by hand', function () {
    $page = familyPage();
    $token = MemorialInvite::issue($page, $page->owner);
    actingAs(User::factory()->create(['name' => null]));

    post(route('family.join.store', $token), [])->assertSessionHasErrors(['name', 'relation']);
    post(route('family.join.store', $token), ['name' => 'রিনা', 'relation_other' => 'ভাইয়ের মেয়ে'])->assertSessionHasNoErrors();

    expect(MemorialMember::sole()->relation)->toBe('ভাইয়ের মেয়ে');
});

it('sends someone already in the family straight to the page', function () {
    $page = familyPage();
    $token = MemorialInvite::issue($page, $page->owner);
    actingAs(memberOf($page));

    post(route('family.join.store', $token), joinFields())->assertRedirect(route('memorials.show', $page));
    expect(MemorialInvite::usable($token))->not->toBeNull();
});

it('does not let another member confirm someone they did not invite', function () {
    $page = familyPage();
    $waiting = MemorialMember::factory()->for($page)->pending()->create(['invited_by' => $page->owner_id]);
    actingAs(memberOf($page));

    Livewire::test(FamilyManager::class, ['memorial' => $page])->call('confirm', $waiting->id)->assertForbidden();
    expect($waiting->fresh()?->status)->toBe(MemberStatus::Pending);
});

it('will not touch a request on another page', function () {
    $page = familyPage();
    $other = MemorialMember::factory()->for(familyPage())->pending()->create();
    actingAs($page->owner);

    Livewire::test(FamilyManager::class, ['memorial' => $page])->call('confirm', $other->id);
    expect($other->fresh()?->status)->toBe(MemberStatus::Pending);
});

it('gives a member a link to send, and nobody else', function () {
    $page = familyPage();
    actingAs(memberOf($page));
    Livewire::test(FamilyManager::class, ['memorial' => $page])->call('invite')->assertSee('wa.me');
    expect(MemorialInvite::query()->count())->toBe(1);

    actingAs(User::factory()->create());
    get(route('memorials.members', $page))->assertNotFound();
    Livewire::test(FamilyManager::class, ['memorial' => $page])->assertForbidden();
});

it('shows the waiting screen only to the person waiting', function () {
    $page = familyPage();
    $waiting = MemorialMember::factory()->for($page)->pending()->create();

    actingAs($waiting->user);
    get(route('family.waiting', $waiting))->assertOk();
    actingAs(User::factory()->create());
    get(route('family.waiting', $waiting))->assertNotFound();
});

it('leaves only the owner to let back in someone who was removed', function () {
    $page = familyPage();
    $inviter = memberOf($page);
    $removed = memberOf($page, ['name' => 'রিনা', 'status' => MemberStatus::Declined, 'decided_by' => $page->owner_id, 'decided_at' => now()]);
    $row = $page->members()->where('user_id', $removed->id)->sole();

    actingAs($removed);
    post(route('family.join.store', MemorialInvite::issue($page, $inviter)), ['name' => 'রিনা', 'relation' => 'বোন']);
    get(route('family.waiting', $row))->assertSee(__('family.wait_asked'));

    actingAs($inviter);
    Livewire::test(FamilyManager::class, ['memorial' => $page])->assertDontSee('রিনা')->call('confirm', $row->id)->assertForbidden();
    actingAs($page->owner);
    Livewire::test(FamilyManager::class, ['memorial' => $page])->assertSee('রিনা')->call('confirm', $row->id);
    expect($row->fresh()?->status)->toBe(MemberStatus::Active);
});

it('links the family list from the page, for the family only', function () {
    $page = familyPage(['visibility' => 'public']);
    $link = route('memorials.members', $page);

    get(route('memorials.show', $page))->assertDontSee($link);
    actingAs(memberOf($page));
    get(route('memorials.show', $page))->assertSee($link);
    actingAs($page->owner);
    get(route('memorials.show', $page))->assertSee($link);
});

it('cannot invite to a page without an owner', function () {
    $page = familyPage();
    $member = memberOf($page);
    $page->owner?->delete();
    actingAs($member);

    Livewire::test(FamilyManager::class, ['memorial' => Memorial::query()->findOrFail($page->id)])->call('invite')->assertForbidden();
});
