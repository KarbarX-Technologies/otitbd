<?php

use App\Actions\DeleteUser;
use App\Actions\TransferMemorial;
use App\Enums\TransferKind;
use App\Enums\TransferStatus;
use App\Livewire\Admin\MemorialForm;
use App\Models\MemorialMember;
use App\Models\MemorialTransfer;
use App\Models\User;
use App\Notifications\PageMoved;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

it('moves the page, keeps the old owner as a member and writes it down', function () {
    $page = familyPage();
    $old = $page->owner;
    $new = memberOf($page, ['name' => 'নাসরিন আক্তার']);
    $new->update(['name' => null]);

    expect(app(TransferMemorial::class)->handle($page, $new, TransferKind::Owner, $new))->toBeTrue();

    $page->refresh();
    expect($page->owner_id)->toBe($new->id)
        ->and($page->members()->active()->pluck('user_id')->all())->toBe([$old?->id])
        ->and($new->fresh()?->name)->toBe('নাসরিন আক্তার')
        ->and(MemorialTransfer::sole()->only(['from_user_id', 'to_user_id', 'kind', 'status']))
        ->toBe(['from_user_id' => $old?->id, 'to_user_id' => $new->id, 'kind' => TransferKind::Owner, 'status' => TransferStatus::Accepted]);
});

it('does nothing when the owner would not change', function () {
    $page = familyPage();

    expect(app(TransferMemorial::class)->handle($page, $page->owner, TransferKind::Admin, null))->toBeFalse()
        ->and(MemorialTransfer::query()->count())->toBe(0);
});

it('ends every other request on the page and forgets the phone number', function () {
    $page = familyPage();
    $offer = MemorialTransfer::factory()->for($page)->create(['from_user_id' => $page->owner_id, 'to_phone' => '+8801712345678']);

    app(TransferMemorial::class)->handle($page, User::factory()->create(), TransferKind::Admin, null, 'কারণ');

    expect($offer->fresh()?->only(['status', 'to_phone']))->toBe(['status' => TransferStatus::Cancelled, 'to_phone' => null]);
});

describe('an admin', function () {
    beforeEach(fn () => actingAs(User::factory()->create(['is_admin' => true])));

    it('must give a reason to move a page that has an owner', function () {
        $page = familyPage();
        $before = $page->owner_id;

        Livewire::test(MemorialForm::class, ['memorial' => $page])->set('ownerPhone', '01712345678')
            ->call('save')->assertHasErrors('transferReason');

        expect($page->fresh()?->owner_id)->toBe($before)
            ->and(User::query()->where('phone', '+8801712345678')->exists())->toBeFalse();
    });

    it('moves it with a reason, which is kept, and tells the old owner', function () {
        Notification::fake();
        $page = familyPage();
        $old = $page->owner;
        $old?->forceFill(['email' => 'old@example.com', 'email_verified_at' => now()])->save();

        Livewire::test(MemorialForm::class, ['memorial' => $page])->set('ownerPhone', '01712345678')
            ->set('transferReason', 'মালিক মারা গেছেন')->call('save')->assertHasNoErrors();

        expect($page->fresh()?->owner?->phone)->toBe('+8801712345678')
            ->and(MemorialTransfer::sole()->reason)->toBe('মালিক মারা গেছেন')
            ->and(MemorialTransfer::sole()->decided_by)->toBe(auth()->id())
            ->and($page->members()->active()->where('user_id', $old?->id)->exists())->toBeTrue();
        Notification::assertSentTo($old, PageMoved::class);
    });

    it('needs a reason to leave a page with no owner too', function () {
        Livewire::test(MemorialForm::class, ['memorial' => familyPage()])->set('ownerPhone', '')
            ->call('save')->assertHasErrors('transferReason');
    });

    it('needs no reason when the owner stays the same or there was none', function () {
        Livewire::test(MemorialForm::class, ['memorial' => familyPage()])->call('save')->assertHasNoErrors();

        $page = familyPage(['owner_id' => null]);
        Livewire::test(MemorialForm::class, ['memorial' => $page])->set('ownerPhone', '01712345678')->call('save')->assertHasNoErrors();
    });

    it('sees the members first when the owner\'s account is gone, and not before', function () {
        $page = familyPage();
        memberOf($page, ['name' => 'নাসরিন আক্তার']);

        get(route('admin.memorials.edit', $page))->assertDontSee('নাসরিন আক্তার');
        $page->owner?->delete();
        get(route('admin.memorials.edit', $page))->assertSee('নাসরিন আক্তার');
    });
});

it('drops the waiting requests of an account that is deleted', function () {
    $page = familyPage();
    MemorialTransfer::factory()->for($page)->create(['from_user_id' => $page->owner_id]);

    app(DeleteUser::class)->handle($page->owner);

    expect(MemorialTransfer::query()->count())->toBe(0);
});

it('keeps a member\'s request to an admin when the owner\'s account is deleted', function () {
    $page = familyPage();
    $member = memberOf($page);
    $request = MemorialTransfer::factory()->request()->for($page)->create(['from_user_id' => $page->owner_id, 'to_user_id' => $member->id]);

    app(DeleteUser::class)->handle($page->owner);
    expect($request->fresh()?->status)->toBe(TransferStatus::Pending);

    app(DeleteUser::class)->handle($member);
    expect($request->fresh())->toBeNull();
});

it('writes a member\'s email safely into the admin\'s button', function () {
    $page = familyPage(['owner_id' => null]);
    $member = User::factory()->create(['phone' => null, 'email' => "o'neil@example.com"]);
    MemorialMember::factory()->for($page)->for($member)->create();
    actingAs(User::factory()->create(['is_admin' => true]));

    get(route('admin.memorials.edit', $page))->assertSee('o\u0027neil@example.com', false)
        ->assertDontSee('o&#039;neil@example.com', false);
});

it('moves the page of an owner with a very long name', function () {
    $page = familyPage();
    $old = $page->owner;
    $old?->update(['name' => str_repeat('ক', 100)]);

    app(TransferMemorial::class)->handle($page, User::factory()->create(), TransferKind::Owner, $old);

    expect($page->members()->sole()->name)->toBe(str_repeat('ক', 80));
});
