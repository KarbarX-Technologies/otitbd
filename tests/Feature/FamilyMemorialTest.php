<?php

use App\Enums\Visibility;
use App\Livewire\MemorialEditor;
use App\Models\Memorial;
use App\Models\User;
use Livewire\Exceptions\PublicPropertyNotFoundException;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

describe('who can use it', function () {
    it('sends someone who is not signed in to sign in first', function () {
        $memorial = Memorial::factory()->create();

        get(route('memorials.create'))->assertRedirect(route('login'));
        get(route('memorials.edit', $memorial))->assertRedirect(route('login'));
    });

    it('opens the new-page form for anyone signed in', function () {
        actingAs(User::factory()->create());

        get(route('memorials.create'))->assertOk()->assertSee('wire:submit="save"', false);
    });

    it('opens the edit form only for the page owner; others are told the page does not exist', function () {
        $owner = User::factory()->create();
        $memorial = Memorial::factory()->familyOnly()->create(['owner_id' => $owner->id]);

        actingAs($owner);
        get(route('memorials.edit', $memorial))->assertOk()->assertSee('wire:submit="save"', false);

        actingAs(User::factory()->create());
        get(route('memorials.edit', $memorial))->assertNotFound();
        get(route('memorials.edit', Memorial::factory()->create()))->assertNotFound();
    });

    it('refuses the form itself to someone who does not own the page', function () {
        $memorial = Memorial::factory()->create(['owner_id' => User::factory()->create()->id]);
        actingAs(User::factory()->create());

        Livewire::test(MemorialEditor::class, ['memorial' => $memorial])->assertForbidden();
    });
});

describe('a new page', function () {
    it('belongs to the person who made it, starts family-only and is never funded by the form', function () {
        $user = User::factory()->create();
        actingAs($user);

        Livewire::test(MemorialEditor::class)
            ->set('nameBn', 'আব্দুল করিম')
            ->set('deathPrecision', 'year')->set('deathValue', '১৯৯৯')
            ->call('save')->assertHasNoErrors();

        $memorial = Memorial::sole();
        expect($memorial->owner_id)->toBe($user->id)
            ->and($memorial->visibility)->toBe(Visibility::Family)
            ->and($memorial->is_living)->toBeFalse()
            ->and($memorial->funded_until)->toBeNull()
            ->and($memorial->death_year)->toBe(1999);
    });

    it('takes the family to their new page', function () {
        actingAs(User::factory()->create());

        $component = Livewire::test(MemorialEditor::class)->set('nameBn', 'আব্দুল করিম')->call('save');

        $component->assertRedirect(route('memorials.show', Memorial::sole()));
    });

    it('needs a name in Bangla and a real date, like the admin form', function () {
        actingAs(User::factory()->create());

        Livewire::test(MemorialEditor::class)->call('save')->assertHasErrors('nameBn');
        Livewire::test(MemorialEditor::class)->set('nameBn', 'আব্দুল করিম')
            ->set('deathPrecision', 'day')->set('deathValue', '2019-02-30')
            ->call('save')->assertHasErrors('deathValue');

        expect(Memorial::query()->count())->toBe(0);
    });

    it('cannot be pointed at someone else\'s page or given a funding year', function () {
        actingAs(User::factory()->create());
        $other = Memorial::factory()->create();

        expect(fn () => Livewire::test(MemorialEditor::class)->set('memorialId', $other->id))->toThrow(CannotUpdateLockedPropertyException::class);
        expect(fn () => Livewire::test(MemorialEditor::class)->set('isLiving', true))->toThrow(CannotUpdateLockedPropertyException::class);
        expect(fn () => Livewire::test(MemorialEditor::class)->set('fundedUntil', '2099'))->toThrow(PublicPropertyNotFoundException::class);
    });
});

describe('editing', function () {
    it('saves the owner\'s changes and keeps the owner and funding', function () {
        $owner = User::factory()->create();
        $memorial = Memorial::factory()->familyOnly()->create(['owner_id' => $owner->id, 'funded_until' => 2035]);
        actingAs($owner);

        Livewire::test(MemorialEditor::class, ['memorial' => $memorial])
            ->assertSet('nameBn', 'রহিমা খাতুন')
            ->set('story', 'নতুন গল্প')->set('visibility', 'public')
            ->call('save')->assertHasNoErrors();

        expect($memorial->fresh()?->only(['story', 'visibility', 'owner_id', 'funded_until']))
            ->toBe(['story' => 'নতুন গল্প', 'visibility' => Visibility::Public, 'owner_id' => $owner->id, 'funded_until' => 2035]);
        expect(Memorial::query()->count())->toBe(1);
    });

    it('never makes a living person public without their consent', function () {
        $owner = User::factory()->create();
        $memorial = Memorial::factory()->living()->familyOnly()->create(['owner_id' => $owner->id]);
        actingAs($owner);

        Livewire::test(MemorialEditor::class, ['memorial' => $memorial])
            ->set('visibility', 'public')->call('save')->assertHasErrors('visibility');

        expect($memorial->fresh()?->visibility)->toBe(Visibility::Family);
    });
});

describe('"আজ স্মরণে"', function () {
    it('is off for a new page and is turned on or off by the owner', function () {
        $owner = User::factory()->create();
        actingAs($owner);

        Livewire::test(MemorialEditor::class)
            ->set('nameBn', 'আব্দুল করিম')
            ->call('save')->assertHasNoErrors();
        $memorial = Memorial::sole();
        expect($memorial->show_on_anniversary)->toBeFalse();

        Livewire::test(MemorialEditor::class, ['memorial' => $memorial])
            ->assertSet('showOnAnniversary', false)
            ->set('showOnAnniversary', true)
            ->call('save')->assertHasNoErrors();
        expect($memorial->fresh()?->show_on_anniversary)->toBeTrue();
    });
});
