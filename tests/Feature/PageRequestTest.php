<?php

use App\Enums\TransferKind;
use App\Enums\TransferStatus;
use App\Livewire\Admin\TransferQueue;
use App\Models\MemorialTransfer;
use App\Models\User;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\travel;

const ASK = ['cause' => 'died', 'reason' => 'তিনি গত মাসে মারা গেছেন।'];

it('lets a member ask, and changes nothing yet', function () {
    $page = familyPage();
    $member = memberOf($page);
    actingAs($member);

    get(route('memorials.ask', $page))->assertOk();
    post(route('memorials.ask.store', $page), ASK)->assertRedirect(route('memorials.members', $page));
    post(route('memorials.ask.store', $page), ASK)->assertRedirect()->assertSessionHas('status', __('family.ask_waiting'));

    expect(MemorialTransfer::sole()->only(['kind', 'to_user_id', 'status']))
        ->toBe(['kind' => TransferKind::Request, 'to_user_id' => $member->id, 'status' => TransferStatus::Pending])
        ->and($page->fresh()?->owner_id)->toBe($page->owner_id);
});

it('needs a cause and a reason', function () {
    $page = familyPage();
    actingAs(memberOf($page));

    post(route('memorials.ask.store', $page), ['cause' => 'x'])
        ->assertSessionHasErrors(['cause' => __('family.ask_cause_required'), 'reason' => __('family.ask_reason_required')]);
    expect(MemorialTransfer::query()->count())->toBe(0);
});

it('is closed to strangers and to the owner', function () {
    $page = familyPage(['visibility' => 'public']);
    foreach ([User::factory()->create(), $page->owner] as $user) {
        actingAs($user);
        get(route('memorials.ask', $page))->assertNotFound();
        post(route('memorials.ask.store', $page), ASK)->assertNotFound();
    }
    expect(MemorialTransfer::query()->count())->toBe(0);
});

it('tells the owner, whose answer the admin sees', function () {
    $page = familyPage();
    $member = memberOf($page, ['name' => 'নাসরিন আক্তার']);
    $request = MemorialTransfer::factory()->request()->for($page)->create(['from_user_id' => $page->owner_id, 'to_user_id' => $member->id]);

    actingAs($page->owner);
    get(route('my.memorials'))->assertSee('নাসরিন আক্তার')->assertSee(__('family.ask_object'));
    post(route('requests.answer', $request), ['answer' => 'objects'])->assertRedirect(route('my.memorials'));

    actingAs(User::factory()->create(['is_admin' => true]));
    get(route('admin.transfers'))->assertOk()->assertSee('নাসরিন আক্তার')->assertSee(__('admin.transfers.objects'));
});

it('lets the owner change their answer until an admin decides', function () {
    $page = familyPage();
    $request = MemorialTransfer::factory()->request()->for($page)->create(['to_user_id' => memberOf($page)->id]);
    actingAs($page->owner);

    post(route('requests.answer', $request), ['answer' => 'agrees']);
    get(route('my.memorials'))->assertSee(__('family.ask_you_agreed'))->assertSee('value="objects"', false)->assertDontSee('value="agrees"', false);
    post(route('requests.answer', $request), ['answer' => 'objects']);
    expect($request->fresh()?->owner_answer)->toBe('objects');

    $request->update(['status' => TransferStatus::Declined]);
    post(route('requests.answer', $request), ['answer' => 'agrees'])->assertNotFound();
    get(route('my.memorials'))->assertDontSee('value="agrees"', false);
    expect($request->fresh()?->owner_answer)->toBe('objects');
});

it('lets only the owner answer', function () {
    $page = familyPage();
    $member = memberOf($page);
    $request = MemorialTransfer::factory()->request()->for($page)->create(['to_user_id' => $member->id]);
    actingAs($member);

    post(route('requests.answer', $request), ['answer' => 'agrees'])->assertNotFound();
    post(route('offers.accept', $request));
    expect($request->fresh()?->owner_answer)->toBeNull()->and($page->fresh()?->owner_id)->toBe($page->owner_id);
});

it('moves the page when the admin approves, and never when the member has left', function () {
    $page = familyPage();
    $old = $page->owner_id;
    $member = memberOf($page);
    $request = MemorialTransfer::factory()->request()->for($page)->create(['to_user_id' => $member->id]);
    actingAs(User::factory()->create(['is_admin' => true]));

    $page->members()->update(['status' => 'declined']);
    Livewire::test(TransferQueue::class)->call('approve', $request->id);
    expect($page->fresh()?->owner_id)->toBe($old);

    $page->members()->update(['status' => 'active']);
    Livewire::test(TransferQueue::class)->call('approve', $request->id);
    expect($page->fresh()?->owner_id)->toBe($member->id)->and($request->fresh()?->status)->toBe(TransferStatus::Accepted)
        ->and($request->fresh()?->reason)->toBe(ASK['reason'])
        ->and($page->members()->active()->pluck('user_id')->all())->toBe([$old]);
});

it('leaves the page with its owner when the admin declines, for good', function () {
    $page = familyPage();
    $request = MemorialTransfer::factory()->request()->for($page)->create(['to_user_id' => memberOf($page)->id]);
    actingAs($admin = User::factory()->create(['is_admin' => true]));

    Livewire::test(TransferQueue::class)->call('decline', $request->id)->call('approve', $request->id);

    expect($page->fresh()?->owner_id)->toBe($page->owner_id)
        ->and($request->fresh()?->only(['status', 'decided_by']))->toBe(['status' => TransferStatus::Declined, 'decided_by' => $admin->id]);
});

it('does not let the queue decide an owner\'s own offer', function () {
    $page = familyPage();
    $offer = MemorialTransfer::factory()->for($page)->create(['from_user_id' => $page->owner_id, 'to_user_id' => memberOf($page)->id]);
    actingAs(User::factory()->create(['is_admin' => true]));

    Livewire::test(TransferQueue::class)->call('approve', $offer->id)->call('decline', $offer->id);

    expect($page->fresh()?->owner_id)->toBe($page->owner_id)->and($offer->fresh()?->status)->toBe(TransferStatus::Pending);
});

it('shows how long the owner has been silent', function () {
    MemorialTransfer::factory()->request()->for(familyPage())->create(['to_user_id' => User::factory()]);
    actingAs(User::factory()->create(['is_admin' => true]));

    Livewire::test(TransferQueue::class)->assertSee(__('admin.transfers.wait_more'));
    travel(15)->days();
    Livewire::test(TransferQueue::class)->assertDontSee(__('admin.transfers.wait_more'))->assertSee('১৫ দিন');
});

it('works on a page whose owner\'s account is gone', function () {
    $page = familyPage();
    $member = memberOf($page);
    $page->owner?->delete();
    actingAs($member);

    post(route('memorials.ask.store', $page), ASK)->assertRedirect();
    expect(MemorialTransfer::query()->count())->toBe(1);
});

it('keeps the queue for admins', function () {
    actingAs(User::factory()->create());

    get(route('admin.transfers'))->assertForbidden();
    Livewire::test(TransferQueue::class)->assertForbidden();
});

it('stops an admin who has lost the right while the queue was open', function () {
    $page = familyPage();
    $request = MemorialTransfer::factory()->request()->for($page)->create(['to_user_id' => memberOf($page)->id]);
    actingAs(User::factory()->create(['is_admin' => true]));
    $open = [Livewire::test(TransferQueue::class), Livewire::test(TransferQueue::class)];
    actingAs(User::factory()->create());

    $open[0]->call('approve', $request->id)->assertForbidden();
    $open[1]->call('decline', $request->id)->assertForbidden();
    expect($request->fresh()?->status)->toBe(TransferStatus::Pending);
});
