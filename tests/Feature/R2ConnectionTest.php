<?php

use App\Livewire\Admin\R2Form;
use App\Models\Setting;
use App\Models\User;
use App\Support\R2;
use App\Support\Settings;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

const R2_ACCOUNT = '0123456789abcdef0123456789abcdef';

function signInAsR2Admin(): void
{
    actingAs(User::factory()->create(['is_admin' => true]));
}

/** @return Testable<R2Form> */
function fillR2Form(): Testable
{
    return Livewire::test(R2Form::class)
        ->set('account', R2_ACCOUNT)
        ->set('key', 'key-id-123')
        ->set('secret', 'secret-456')
        ->set('mediaBucket', 'otitbd-media')
        ->set('publicUrl', 'https://media.otitbd.com/')
        ->set('backupBucket', 'otitbd-backups');
}

it('saves the connection with the keys encrypted, and never shows them back', function () {
    signInAsR2Admin();

    fillR2Form()->call('save')->assertHasNoErrors()->assertRedirect(route('admin.integrations'));

    $stored = Setting::query()->whereIn('key', ['r2.key', 'r2.secret'])->pluck('value')->implode(' ');
    expect(str_contains($stored, 'key-id-123') || str_contains($stored, 'secret-456'))->toBeFalse()
        ->and(R2::settings())->toBe([
            'account' => R2_ACCOUNT, 'key' => 'key-id-123', 'secret' => 'secret-456',
            'media_bucket' => 'otitbd-media', 'public_url' => 'https://media.otitbd.com', 'backup_bucket' => 'otitbd-backups',
        ]);

    get(route('admin.integrations'))->assertOk()->assertDontSee('key-id-123')->assertDontSee('secret-456');
    Livewire::test(R2Form::class)->assertSet('key', '')->assertSet('secret', '');
});

it('keeps the saved keys when both boxes are left empty', function () {
    signInAsR2Admin();
    fillR2Form()->call('save');

    Livewire::test(R2Form::class)->set('publicUrl', 'https://cdn.otitbd.com')->call('save')->assertHasNoErrors();

    expect(R2::settings())->toMatchArray(['key' => 'key-id-123', 'secret' => 'secret-456', 'public_url' => 'https://cdn.otitbd.com']);
});

it('refuses the public media bucket for backups', function () {
    signInAsR2Admin();

    fillR2Form()->set('backupBucket', 'otitbd-media')->call('save')->assertHasErrors(['backupBucket']);

    expect(R2::configured())->toBeFalse();
});

it('rejects a bad account id, bucket name or address', function (string $field, string $value) {
    signInAsR2Admin();

    fillR2Form()->set($field, $value)->call('save')->assertHasErrors([$field]);
})->with([
    ['account', 'not-an-account'],
    ['mediaBucket', 'Bad_Bucket'],
    ['publicUrl', 'http://media.otitbd.com'],
    ['key', ''],
]);

it('is not configured until every part is saved', function () {
    Settings::set('r2.account', R2_ACCOUNT);

    expect(R2::configured())->toBeFalse()->and(R2::media())->toBeNull()->and(R2::backups())->toBeNull();
});

it('builds each bucket on the R2 endpoint', function () {
    signInAsR2Admin();
    fillR2Form()->call('save');

    expect(R2::media()->url('a.webp'))->toBe('https://media.otitbd.com/a.webp');
});

it('tests the media bucket through its public address', function () {
    signInAsR2Admin();
    fillR2Form()->call('save');
    R2::fake();
    Http::fake(fn ($request) => Http::response(Storage::disk('r2-media')->get(str_replace('https://media.otitbd.com/', '', $request->url())) ?? ''));

    Livewire::test(R2Form::class)->call('testMedia')->assertHasNoErrors()->assertRedirect(route('admin.integrations'));

    expect(Storage::disk('r2-media')->allFiles())->toBe([]);
});

it('says so when the media address does not serve the file', function () {
    signInAsR2Admin();
    fillR2Form()->call('save');
    R2::fake();
    Http::fake(fn () => Http::response('', 404));

    Livewire::test(R2Form::class)->call('testMedia')->assertHasErrors(['r2']);
});

it('tests the backup bucket and leaves nothing behind', function () {
    signInAsR2Admin();
    R2::fake();

    Livewire::test(R2Form::class)->call('testBackups')->assertHasNoErrors();

    expect(Storage::disk('r2-backup')->allFiles())->toBe([]);
});

it('keeps everyone but admins out', function () {
    actingAs(User::factory()->create());

    Livewire::test(R2Form::class)->assertForbidden();
});
