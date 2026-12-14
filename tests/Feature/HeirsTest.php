<?php

use App\Livewire\HeirManager;
use App\Models\Memorial;
use App\Models\MemorialHeir;
use App\Models\User;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

/** A person and their own page, made while alive. */
function ownPageOf(User $user): Memorial
{
    return Memorial::factory()->living()->familyOnly()->create([
        'owner_id' => $user->id,
        'subject_user_id' => $user->id,
    ]);
}

describe('naming heirs', function () {
    it('lets the owner add an heir, stored as E.164 with a note', function () {
        $user = User::factory()->create(['phone' => '+8801711111111']);
        $memorial = ownPageOf($user);
        actingAs($user);

        Livewire::test(HeirManager::class, ['memorial' => $memorial])
            ->set('phone', '০১৮১২ ৩৪৫-৬৭৮')->set('note', 'বড় ছেলে')
            ->call('add')->assertHasNoErrors()
            ->assertSet('phone', '')
            ->assertSee('০১৮১২৩৪৫৬৭৮')->assertSee('বড় ছেলে');

        expect(MemorialHeir::sole()->only(['memorial_id', 'phone', 'note']))
            ->toBe(['memorial_id' => $memorial->id, 'phone' => '+8801812345678', 'note' => 'বড় ছেলে']);
    });

    it('shows the section on the owner\'s own edit page', function () {
        $user = User::factory()->create();
        $memorial = ownPageOf($user);
        actingAs($user);

        get(route('memorials.edit', $memorial))->assertOk()->assertSee(__('heirs.heading'));
    });

    it('lets the owner remove an heir', function () {
        $user = User::factory()->create();
        $memorial = ownPageOf($user);
        $heir = MemorialHeir::factory()->for($memorial)->create();
        actingAs($user);

        Livewire::test(HeirManager::class, ['memorial' => $memorial])->call('remove', $heir->id);

        expect(MemorialHeir::query()->count())->toBe(0);
    });

    it('refuses a number that is not a Bangladesh mobile', function (string $typed) {
        $user = User::factory()->create();
        actingAs($user);

        Livewire::test(HeirManager::class, ['memorial' => ownPageOf($user)])
            ->set('phone', $typed)->call('add')->assertHasErrors('phone');

        expect(MemorialHeir::query()->count())->toBe(0);
    })->with(['', '12345', '01212345678', 'abc']);

    it('refuses the owner\'s own number', function () {
        $user = User::factory()->create(['phone' => '+8801711111111']);
        actingAs($user);

        Livewire::test(HeirManager::class, ['memorial' => ownPageOf($user)])
            ->set('phone', '01711111111')->call('add')->assertHasErrors('phone');

        expect(MemorialHeir::query()->count())->toBe(0);
    });

    it('refuses the same number twice', function () {
        $user = User::factory()->create();
        $memorial = ownPageOf($user);
        MemorialHeir::factory()->for($memorial)->create(['phone' => '+8801812345678']);
        actingAs($user);

        Livewire::test(HeirManager::class, ['memorial' => $memorial])
            ->set('phone', '+880 1812-345678')->call('add')->assertHasErrors('phone');

        expect(MemorialHeir::query()->count())->toBe(1);
    });

    it('stops at five heirs', function () {
        $user = User::factory()->create();
        $memorial = ownPageOf($user);
        MemorialHeir::factory()->count(5)->for($memorial)->create();
        actingAs($user);

        Livewire::test(HeirManager::class, ['memorial' => $memorial])
            ->assertDontSee('wire:submit="add"', false)
            ->set('phone', '01812345678')->call('add')->assertHasErrors('phone');

        expect(MemorialHeir::query()->count())->toBe(5);
    });
});

describe('who may', function () {
    it('refuses anyone but the owner of an own page while alive', function (string $who) {
        $owner = User::factory()->create();
        [$user, $memorial] = match ($who) {
            'another user' => [User::factory()->create(), ownPageOf($owner)],
            'an admin' => [User::factory()->create(['is_admin' => true]), ownPageOf($owner)],
            'a guest' => [null, ownPageOf($owner)],
            'owner of an ordinary page' => [$owner, Memorial::factory()->familyOnly()->create(['owner_id' => $owner->id])],
            'owner of an admin-made living page' => [$owner, Memorial::factory()->living()->familyOnly()->create(['owner_id' => $owner->id])],
            'after the death' => [$owner, Memorial::factory()->familyOnly()->create(['owner_id' => $owner->id, 'subject_user_id' => $owner->id])],
            default => throw new InvalidArgumentException("Unknown case: $who"),
        };
        if ($user !== null) {
            actingAs($user);
        }

        Livewire::test(HeirManager::class, ['memorial' => $memorial])->assertForbidden();
    })->with(['another user', 'an admin', 'a guest', 'owner of an ordinary page', 'owner of an admin-made living page', 'after the death']);

    it('checks again on every action', function () {
        $owner = User::factory()->create();
        $memorial = ownPageOf($owner);
        $heir = MemorialHeir::factory()->for($memorial)->create();
        actingAs($owner);
        $removing = Livewire::test(HeirManager::class, ['memorial' => $memorial]);
        $adding = Livewire::test(HeirManager::class, ['memorial' => $memorial])->set('phone', '01812345678');

        $memorial->update(['owner_id' => User::factory()->create()->id]);

        $removing->call('remove', $heir->id)->assertForbidden();
        $adding->call('add')->assertForbidden();
        expect(MemorialHeir::query()->count())->toBe(1);
    });

    it('cannot remove an heir from someone else\'s page', function () {
        $owner = User::factory()->create();
        $memorial = ownPageOf($owner);
        $otherHeir = MemorialHeir::factory()->for(ownPageOf(User::factory()->create()))->create();
        actingAs($owner);

        Livewire::test(HeirManager::class, ['memorial' => $memorial])->call('remove', $otherHeir->id);

        expect($otherHeir->fresh())->not->toBeNull();
    });

    it('does not show the section on other pages', function () {
        $owner = User::factory()->create();
        $memorial = Memorial::factory()->familyOnly()->create(['owner_id' => $owner->id]);
        actingAs($owner);

        get(route('memorials.edit', $memorial))->assertOk()->assertDontSee(__('heirs.heading'));
    });
});

it('never shows heirs\' numbers on the page itself, even to the owner', function () {
    $user = User::factory()->create();
    $memorial = ownPageOf($user);
    MemorialHeir::factory()->for($memorial)->create(['phone' => '+8801812345678']);
    actingAs($user);

    get(route('memorials.show', $memorial))->assertOk()
        ->assertDontSee('01812345678')->assertDontSee('০১৮১২৩৪৫৬৭৮');
});
