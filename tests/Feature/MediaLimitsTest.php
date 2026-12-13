<?php

use App\Livewire\Admin\MediaLimitsForm;
use App\Models\User;
use App\Support\MediaLimits;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

function signInAsSettingsAdmin(): void
{
    actingAs(User::factory()->create(['is_admin' => true]));
}

it('uses the defaults until an admin changes them', function () {
    expect(MediaLimits::all())->toBe([
        'photo_max_mb' => 20,
        'video_max_mb' => 1000,
        'video_max_minutes' => 30,
        'photos_per_page' => 300,
        'videos_per_page' => 20,
    ])
        ->and(MediaLimits::photoMaxBytes())->toBe(20 * 1024 * 1024)
        ->and(MediaLimits::videoMaxSeconds())->toBe(1800);
});

it('lets an admin change a limit, typed in Bengali digits, with effect at once', function () {
    signInAsSettingsAdmin();

    Livewire::test(MediaLimitsForm::class)
        ->assertSet('limits.photo_max_mb', '20')
        ->set('limits.photo_max_mb', '১৫')
        ->set('limits.video_max_minutes', '5')
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('admin.settings'));

    expect(MediaLimits::photoMaxBytes())->toBe(15 * 1024 * 1024)
        ->and(MediaLimits::videoMaxSeconds())->toBe(300)
        ->and(MediaLimits::videosPerPage())->toBe(20);
});

it('rejects values outside the allowed range or not whole numbers', function (string $field, string $value) {
    signInAsSettingsAdmin();

    Livewire::test(MediaLimitsForm::class)
        ->set('limits.'.$field, $value)
        ->call('save')
        ->assertHasErrors(['limits.'.$field]);

    expect(MediaLimits::all()[$field])->toBe(MediaLimits::FIELDS[$field]['default']);
})->with([
    ['photo_max_mb', '0'],
    ['photo_max_mb', '51'],
    ['video_max_mb', '2001'],
    ['video_max_minutes', '1.5'],
    ['photos_per_page', 'many'],
    ['videos_per_page', ''],
]);

it('shows the settings page to admins only', function () {
    get(route('admin.settings'))->assertRedirect(route('login'));

    actingAs(User::factory()->create());
    get(route('admin.settings'))->assertForbidden();
    Livewire::test(MediaLimitsForm::class)->assertForbidden();

    signInAsSettingsAdmin();
    get(route('admin.settings'))->assertOk()->assertSee(__('admin.settings.media_heading'));
});
