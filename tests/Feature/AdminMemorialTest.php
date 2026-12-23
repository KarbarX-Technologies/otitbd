<?php

use App\Enums\DatePrecision;
use App\Enums\Visibility;
use App\Livewire\Admin\MemorialForm;
use App\Models\District;
use App\Models\Memorial;
use App\Models\Upazila;
use App\Models\User;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertDatabaseHas;
use function Pest\Laravel\assertDatabaseMissing;
use function Pest\Laravel\delete;
use function Pest\Laravel\get;

function asAdmin(): void
{
    actingAs(User::factory()->create(['is_admin' => true]));
}

/** @return Testable<MemorialForm> */
function form(): Testable
{
    return Livewire::test(MemorialForm::class)->set('nameBn', 'আব্দুল করিম');
}

describe('who can use it', function () {
    it('opens the list, the new form and the edit form for an admin', function () {
        $memorial = Memorial::factory()->familyOnly()->create(['name_bn' => 'গোপন নাম']);
        asAdmin();

        get(route('admin.memorials.index'))->assertOk()->assertSee('গোপন নাম');
        get(route('admin.memorials.create'))->assertOk()->assertSee('wire:submit="save"', false);
        get(route('admin.memorials.edit', $memorial))->assertOk()->assertSee('wire:submit="save"', false);
    });

    it('is closed to anyone who is not an admin, the form itself included', function () {
        $memorial = Memorial::factory()->create();
        actingAs(User::factory()->create());

        get(route('admin.memorials.index'))->assertForbidden();
        get(route('admin.memorials.create'))->assertForbidden();
        delete(route('admin.memorials.destroy', $memorial))->assertForbidden();
        Livewire::test(MemorialForm::class)->assertForbidden();

        assertDatabaseHas('memorials', ['id' => $memorial->id]);
    });
});

describe('a new page', function () {
    it('is family-only unless the admin says otherwise', function () {
        asAdmin();

        form()->call('save')->assertHasNoErrors();

        $memorial = Memorial::sole();
        expect($memorial->visibility)->toBe(Visibility::Family)
            ->and($memorial->owner_id)->toBeNull()
            ->and($memorial->isPubliclyListed())->toBeFalse();
    });

    it('opens for photos when nobody looks after it yet, else goes back to the list', function () {
        asAdmin();

        $component = form()->call('save');
        $component->assertRedirect(route('admin.memorials.edit', Memorial::sole()));

        form()->set('ownerPhone', '01712345678')->call('save')->assertRedirect(route('admin.memorials.index'));
    });

    it('keeps how exactly each date is known, reading Bengali digits', function () {
        asAdmin();

        form()->set('birthPrecision', 'about')->set('birthValue', '১৯৪৮')
            ->set('deathPrecision', 'day')->set('deathValue', '2019-03-14')
            ->call('save')->assertHasNoErrors();

        $memorial = Memorial::sole();
        expect($memorial->birth_date?->format('Y-m-d'))->toBe('1948-01-01')
            ->and($memorial->birth_precision)->toBe(DatePrecision::About)
            ->and($memorial->death_date?->format('Y-m-d'))->toBe('2019-03-14')
            ->and($memorial->death_precision)->toBe(DatePrecision::Day);
    });

    it('refuses impossible dates', function (string $precision, string $value) {
        asAdmin();

        form()->set('deathPrecision', $precision)->set('deathValue', $value)->call('save')->assertHasErrors('deathValue');

        expect(Memorial::query()->count())->toBe(0);
    })->with([
        'no date' => ['day', ''],
        'not a date' => ['day', '2019-02-30'],
        'in the future' => ['day', now()->addYear()->format('Y-m-d')],
        'bad year' => ['year', '19'],
    ]);

    it('refuses a death before the birth', function () {
        asAdmin();

        form()->set('birthPrecision', 'year')->set('birthValue', '1990')
            ->set('deathPrecision', 'year')->set('deathValue', '1980')
            ->call('save')->assertHasErrors('deathValue');
    });

    it('needs a name in Bangla', function () {
        asAdmin();

        Livewire::test(MemorialForm::class)->call('save')->assertHasErrors('nameBn');
    });

    it('drops an upazila that is not in the chosen district', function () {
        asAdmin();
        $district = District::factory()->create();
        $elsewhere = Upazila::factory()->create();

        form()->set('district', $district->id)->set('upazila', $elsewhere->id)->call('save')->assertHasNoErrors();

        expect(Memorial::sole()->only(['district_id', 'upazila_id']))->toBe(['district_id' => $district->id, 'upazila_id' => null]);
    });

    it('gives the page an owner by phone, opening an account for a new number', function () {
        asAdmin();

        form()->set('ownerPhone', '০১৭১২-৩৪৫৬৭৮')->call('save')->assertHasNoErrors();

        expect(Memorial::sole()->owner?->phone)->toBe('+8801712345678');
    });

    it('refuses an owner number that is not a Bangladesh mobile', function () {
        asAdmin();

        form()->set('ownerPhone', '12345')->call('save')->assertHasErrors('ownerPhone');
    });
});

describe('giving a page to a relative', function () {
    it('lets the relative named by phone open and edit it', function () {
        $relative = User::factory()->create(['phone' => '+8801712345678']);
        $memorial = Memorial::factory()->familyOnly()->create();
        asAdmin();

        Livewire::test(MemorialForm::class, ['memorial' => $memorial])->set('ownerPhone', '01712345678')->call('save')->assertHasNoErrors();

        actingAs($relative);
        get(route('memorials.show', $memorial))->assertOk();
        get(route('memorials.edit', $memorial))->assertOk();
    });

    it('finds a relative by their confirmed email, whatever its case', function () {
        $relative = User::factory()->create(['phone' => null, 'email' => 'rina@example.com', 'email_verified_at' => now()]);
        $memorial = Memorial::factory()->familyOnly()->create();
        asAdmin();

        Livewire::test(MemorialForm::class, ['memorial' => $memorial])->set('ownerPhone', ' Rina@Example.com ')->call('save')->assertHasNoErrors();

        expect($memorial->fresh()?->owner_id)->toBe($relative->id);
        actingAs($relative);
        get(route('memorials.edit', $memorial))->assertOk();
    });

    it('refuses an email that is unknown or not confirmed', function (string $email) {
        User::factory()->create(['phone' => null, 'email' => 'waiting@example.com', 'email_verified_at' => null]);
        $memorial = Memorial::factory()->familyOnly()->create();
        asAdmin();

        Livewire::test(MemorialForm::class, ['memorial' => $memorial])->set('ownerPhone', $email)->call('save')
            ->assertHasErrors('ownerPhone')->assertSee(__('admin.memorial.owner_email_unknown'));

        expect($memorial->fresh()?->owner_id)->toBeNull();
    })->with(['unknown' => 'nobody@example.com', 'not confirmed' => 'waiting@example.com']);

    it('keeps an owner who has only an email when the page is saved again', function () {
        $relative = User::factory()->create(['phone' => null, 'email' => 'rina@example.com', 'email_verified_at' => now()]);
        $memorial = Memorial::factory()->create(['owner_id' => $relative->id]);
        asAdmin();

        get(route('admin.memorials.index'))->assertSee('rina@example.com');
        Livewire::test(MemorialForm::class, ['memorial' => $memorial])
            ->assertSet('ownerPhone', 'rina@example.com')->call('save')->assertHasNoErrors();

        expect($memorial->fresh()?->owner_id)->toBe($relative->id);
    });
});

describe('a living person', function () {
    it('can never be made public without their consent', function () {
        asAdmin();

        form()->set('isLiving', true)->set('visibility', 'public')->call('save')->assertHasErrors('livingConsent');

        expect(Memorial::query()->count())->toBe(0);
    });

    it('can be public once they have consented, and has no death date', function () {
        asAdmin();

        form()->set('deathPrecision', 'year')->set('deathValue', '2001')
            ->set('isLiving', true)->set('livingConsent', true)->set('visibility', 'public')
            ->call('save')->assertHasNoErrors();

        $memorial = Memorial::sole();
        expect($memorial->living_consent_at)->not->toBeNull()
            ->and($memorial->death_date)->toBeNull()
            ->and($memorial->isPubliclyListed())->toBeTrue();
    });

    it('loses consent when the box is unticked, so the page drops out of search', function () {
        asAdmin();
        $memorial = Memorial::factory()->living(consented: true)->create();

        Livewire::test(MemorialForm::class, ['memorial' => $memorial])
            ->assertSet('livingConsent', true)
            ->set('livingConsent', false)->set('visibility', 'family')->call('save')->assertHasNoErrors();

        expect($memorial->fresh()?->living_consent_at)->toBeNull();
    });
});

describe('editing and deleting', function () {
    it('loads a page and saves changes to it', function () {
        asAdmin();
        $memorial = Memorial::factory()->create();

        Livewire::test(MemorialForm::class, ['memorial' => $memorial])
            ->assertSet('nameBn', 'রহিমা খাতুন')->assertSet('birthPrecision', 'year')->assertSet('birthValue', '1948')
            ->set('story', 'প্রথম অনুচ্ছেদ')->set('fundedUntil', '২০৩৫')
            ->call('save')->assertHasNoErrors();

        expect($memorial->fresh()?->only(['story', 'funded_until', 'slug']))
            ->toBe(['story' => 'প্রথম অনুচ্ছেদ', 'funded_until' => 2035, 'slug' => $memorial->slug]);
        expect(Memorial::query()->count())->toBe(1);
    });

    it('deletes a page', function () {
        $memorial = Memorial::factory()->create();

        asAdmin();
        delete(route('admin.memorials.destroy', $memorial))->assertRedirect(route('admin.memorials.index'));

        assertDatabaseMissing('memorials', ['id' => $memorial->id]);
    });
});
