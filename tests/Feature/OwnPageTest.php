<?php

use App\Enums\Visibility;
use App\Livewire\MemorialEditor;
use App\Models\Memorial;
use App\Models\User;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

/** Make the signed-in person's own page through the form, as they would. */
function makeOwnPage(User $user, string $name = 'নিজাম উদ্দিন'): Memorial
{
    actingAs($user);
    Livewire::test(MemorialEditor::class, ['own' => true])
        ->set('nameBn', $name)
        ->call('save')->assertHasNoErrors();

    return Memorial::query()->where('subject_user_id', $user->id)->sole();
}

describe('making it', function () {
    it('sends someone who is not signed in to sign in first', function () {
        get(route('memorials.create-own'))->assertRedirect(route('login'));
    });

    it('opens the form with no death date and no visibility choice', function () {
        actingAs(User::factory()->create());

        get(route('memorials.create-own'))->assertOk()
            ->assertSee(__('editor.own_title'))
            ->assertSee(__('editor.own_page_visibility'))
            ->assertDontSee('value="public"', false)
            ->assertDontSee(__('admin.memorial.death'));
    });

    it('is about the person who made it, living, owned by them and family-only', function () {
        $user = User::factory()->create();

        $memorial = makeOwnPage($user);

        expect($memorial->owner_id)->toBe($user->id)
            ->and($memorial->subject_user_id)->toBe($user->id)
            ->and($memorial->is_living)->toBeTrue()
            ->and($memorial->death_date)->toBeNull()
            ->and($memorial->living_consent_at)->toBeNull()
            ->and($memorial->visibility)->toBe(Visibility::Family)
            ->and($user->ownPage()->first()?->is($memorial))->toBeTrue();
    });

    it('ignores a death date sent with it', function () {
        actingAs(User::factory()->create());

        Livewire::test(MemorialEditor::class, ['own' => true])
            ->set('nameBn', 'নিজাম উদ্দিন')
            ->set('deathPrecision', 'year')->set('deathValue', '২০২০')
            ->call('save')->assertHasNoErrors();

        expect(Memorial::sole()->death_date)->toBeNull();
    });

    it('gives each person one: a second visit or a second save opens the page they have', function () {
        $user = User::factory()->create();
        $memorial = makeOwnPage($user);

        get(route('memorials.create-own'))->assertRedirect(route('memorials.edit', $memorial));

        Livewire::test(MemorialEditor::class, ['own' => true])
            ->set('nameBn', 'আরেকটি')
            ->call('save')->assertRedirect(route('memorials.edit', $memorial));

        expect(Memorial::query()->count())->toBe(1);
    });

    it('cannot be turned on in an ordinary form', function () {
        actingAs(User::factory()->create());

        expect(fn () => Livewire::test(MemorialEditor::class)->set('isOwnPage', true))->toThrow(CannotUpdateLockedPropertyException::class);
    });

    it('leaves an ordinary new page as before: not living, about nobody', function () {
        actingAs(User::factory()->create());

        Livewire::test(MemorialEditor::class)->set('nameBn', 'আব্দুল করিম')->call('save')->assertHasNoErrors();

        expect(Memorial::sole()->only(['is_living', 'subject_user_id']))->toBe(['is_living' => false, 'subject_user_id' => null]);
    });
});

describe('keeping it private while alive', function () {
    it('refuses public or link when making it', function (string $visibility) {
        actingAs(User::factory()->create());

        Livewire::test(MemorialEditor::class, ['own' => true])
            ->set('nameBn', 'নিজাম উদ্দিন')->set('visibility', $visibility)
            ->call('save')->assertHasErrors('visibility');

        expect(Memorial::query()->count())->toBe(0);
    })->with(['public', 'link']);

    it('refuses public or link when editing it', function (string $visibility) {
        $user = User::factory()->create();
        $memorial = makeOwnPage($user);

        Livewire::test(MemorialEditor::class, ['memorial' => $memorial])
            ->assertSet('isOwnPage', true)
            ->set('visibility', $visibility)->call('save')->assertHasErrors('visibility');

        expect($memorial->fresh()?->visibility)->toBe(Visibility::Family);
    })->with(['public', 'link']);

    it('is seen by its owner only', function () {
        $user = User::factory()->create();
        $memorial = makeOwnPage($user, 'নিজাম উদ্দিন');

        get(route('memorials.show', $memorial))->assertOk()->assertSee('নিজাম উদ্দিন');

        actingAs(User::factory()->create());
        get(route('memorials.show', $memorial))->assertNotFound();
        get(route('memorials.show', [$memorial, 'key' => $memorial->link_token]))->assertNotFound();
        get(route('memorials.edit', $memorial))->assertNotFound();
        get(route('memorials.card', $memorial))->assertNotFound();
    });

    it('never shows up in search or on the home page', function () {
        $memorial = makeOwnPage(User::factory()->create(), 'নিজাম উদ্দিন');
        auth()->logout();

        expect(Memorial::query()->publiclyListed()->whereKey($memorial->id)->exists())->toBeFalse();
        get(route('search', ['q' => 'নিজাম']))->assertOk()->assertDontSee('নিজাম উদ্দিন');
        get(route('home'))->assertOk()->assertDontSee('নিজাম উদ্দিন');
    });
});

describe('my pages', function () {
    it('offers to make one until the person has it, then marks it', function () {
        $user = User::factory()->create();
        actingAs($user);

        get(route('my.memorials'))->assertSee(route('memorials.create-own'))->assertDontSee(__('editor.own_badge').'</span>', false);

        makeOwnPage($user);

        get(route('my.memorials'))->assertDontSee(route('memorials.create-own'))->assertSee(__('editor.own_badge'));
    });
});
