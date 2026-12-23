<?php

use App\Livewire\Admin\BackupsPage;
use App\Models\Setting;
use App\Models\User;
use App\Support\Backup\BackupFile;
use App\Support\Backup\BackupRetention;
use App\Support\Backup\BackupSchedule;
use App\Support\Backup\DatabaseBackup;
use App\Support\R2;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\artisan;
use function Pest\Laravel\get;
use function Pest\Laravel\travelTo;

/** Backups in tests go to a temporary folder, never the real storage. */
beforeEach(function () {
    $storage = sys_get_temp_dir().'/otitbd-backup-test-'.uniqid();
    File::ensureDirectoryExists($storage.'/app');
    app()->useStoragePath($storage);
});

/** Runs even when the setup failed before the switch above; storage_path() is then the real folder. */
afterEach(function () {
    if (str_starts_with(storage_path(), sys_get_temp_dir().'/otitbd-backup-test-')) {
        File::deleteDirectory(storage_path());
    }
});

function signInAsBackupAdmin(): void
{
    actingAs(User::factory()->create(['is_admin' => true]));
}

function dhaka(string $time): CarbonImmutable
{
    return CarbonImmutable::parse($time, 'Asia/Dhaka');
}

function saveR2ForBackups(): void
{
    Settings::set('r2.account', '0123456789abcdef0123456789abcdef');
    Settings::setSecret('r2.key', 'k');
    Settings::setSecret('r2.secret', 's');
    Settings::set('r2.media_bucket', 'otitbd-media');
    Settings::set('r2.public_url', 'https://media.otitbd.com');
    Settings::set('r2.backup_bucket', 'otitbd-backups');
    R2::fake();
}

describe('the schedule', function () {
    it('runs every 6 hours from the start hour, Dhaka time', function () {
        expect(BackupSchedule::slotStart(dhaka('2026-12-14 09:30'), 6, 2)->setTimezone('Asia/Dhaka')->format('Y-m-d H:i'))->toBe('2026-12-14 08:00')
            ->and(BackupSchedule::next(dhaka('2026-12-14 09:30'), 6, 2)->setTimezone('Asia/Dhaka')->format('H:i'))->toBe('14:00');
    });

    it('is due once per slot', function () {
        $now = dhaka('2026-12-14 03:05');

        expect(BackupSchedule::isDue($now, 24, 3, null))->toBeTrue()
            ->and(BackupSchedule::isDue($now, 24, 3, dhaka('2026-12-14 03:01')))->toBeFalse()
            ->and(BackupSchedule::isDue($now, 24, 3, dhaka('2026-12-13 03:01')))->toBeTrue();
    });

    it('runs weekly on Saturday', function () {
        expect(BackupSchedule::slotStart(dhaka('2026-12-16 12:00'), 168, 3)->setTimezone('Asia/Dhaka')->format('l H:i'))->toBe('Saturday 03:00');
    });
});

describe('cleanup and file names', function () {
    it('deletes old files but always keeps the newest three', function () {
        $now = CarbonImmutable::parse('2026-12-14 12:00');
        $files = collect(range(0, 5))->map(fn (int $daysAgo): array => [
            'name' => BackupFile::make($now->subDays($daysAgo * 10)), 'size' => 1, 'time' => $now->subDays($daysAgo * 10),
        ])->all();

        $deleted = BackupRetention::toDelete($files, 15, $now);

        expect($deleted)->toBe([$files[3]['name'], $files[4]['name'], $files[5]['name']])
            ->and(BackupRetention::toDelete(array_slice($files, 0, 3), 1, $now))->toBe([]);
    });

    it('accepts only names it writes', function (string $name, bool $valid) {
        expect(BackupFile::valid($name))->toBe($valid);
    })->with([
        ['otitbd-db-2026-12-14_030000.dump', true],
        ['pre-restore-2026-12-14_030000.dump', true],
        ['../.env', false],
        ['otitbd-db-2026-12-14_030000.dump/../../x', false],
        ['otitbd-db-2026-12-14.sql', false],
    ]);
});

describe('making a backup', function () {
    it('dumps the database, checks it and keeps it on the server', function () {
        artisan('otitbd:backup')->assertSuccessful();

        $files = (new DatabaseBackup)->local()->list();
        expect($files)->toHaveCount(1)
            ->and($files[0]['size'])->toBeGreaterThan(1000)
            ->and((new DatabaseBackup)->state()->read()['history'][0]['status'])->toBe('ok');
    });

    it('copies the backup to the private R2 bucket when switched on', function () {
        saveR2ForBackups();
        Settings::set('backup.r2_enabled', '1');

        artisan('otitbd:backup')->assertSuccessful();

        $name = (new DatabaseBackup)->local()->list()[0]['name'];
        expect(Storage::disk('r2-backup')->exists('database/'.$name))->toBeTrue()
            ->and(Storage::disk('r2-media')->allFiles())->toBe([])
            ->and((new DatabaseBackup)->state()->read()['history'][0]['uploaded'])->toBe(['r2']);
    });

    it('copies the backup to Dropbox in an upload session', function () {
        Settings::set('backup.dropbox_app_key', 'appkey');
        Settings::setSecret('backup.dropbox_app_secret', 'appsecret');
        Settings::setSecret('backup.dropbox_refresh_token', 'refresh');
        Settings::set('backup.dropbox_enabled', '1');
        Http::fake([
            'api.dropboxapi.com/oauth2/token' => Http::response(['access_token' => 'token']),
            'content.dropboxapi.com/2/files/upload_session/start' => Http::response(['session_id' => 'abc']),
            'content.dropboxapi.com/2/files/upload_session/finish' => Http::response(['name' => 'x']),
            'api.dropboxapi.com/2/files/list_folder' => Http::response(['entries' => [], 'has_more' => false]),
        ]);

        artisan('otitbd:backup')->assertSuccessful();

        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/upload_session/finish')
            && str_starts_with(json_decode($request->header('Dropbox-API-Arg')[0], true)['commit']['path'], '/otitbd-backups/otitbd-db-'));
        expect((new DatabaseBackup)->state()->read()['history'][0]['uploaded'])->toBe(['dropbox']);
    });

    it('keeps the server copy and reports it when a cloud copy fails', function () {
        Settings::set('backup.dropbox_app_key', 'appkey');
        Settings::setSecret('backup.dropbox_app_secret', 'appsecret');
        Settings::setSecret('backup.dropbox_refresh_token', 'refresh');
        Settings::set('backup.dropbox_enabled', '1');
        Http::fake(['*' => Http::response('nope', 500)]);

        artisan('otitbd:backup')->assertSuccessful();

        $run = (new DatabaseBackup)->state()->read()['history'][0];
        expect($run['status'])->toBe('warning')->and($run['uploaded'])->toBe([])
            ->and((new DatabaseBackup)->local()->list())->toHaveCount(1);
    });

    it('runs the schedule once per slot and refuses a second backup while one waits', function () {
        Settings::set('backup.enabled', '1');
        Settings::set('backup.frequency', 24);
        Settings::set('backup.start_hour', 3);
        travelTo(dhaka('2026-12-14 03:01'));

        artisan('otitbd:backup-tick')->assertSuccessful();
        artisan('otitbd:backup-tick')->assertSuccessful();
        expect((new DatabaseBackup)->state()->read()['history'])->toHaveCount(1);

        $state = (new DatabaseBackup)->state();
        expect($state->request(['by' => 'admin']))->toBeTrue()->and($state->request(['by' => 'admin']))->toBeFalse();
    });

    it('runs the tick every minute', function () {
        $commands = collect(app(Schedule::class)->events())->map(fn (Event $event): string => (string) $event->command);

        expect($commands->contains(fn (string $command): bool => str_contains($command, 'otitbd:backup-tick')))->toBeTrue();
    });
});

describe('deleting a backup', function () {
    it('deletes every copy and its row, after an admin confirms', function () {
        saveR2ForBackups();
        Settings::set('backup.r2_enabled', '1');
        Settings::set('backup.dropbox_app_key', 'appkey');
        Settings::setSecret('backup.dropbox_app_secret', 'appsecret');
        Settings::setSecret('backup.dropbox_refresh_token', 'refresh');
        Settings::set('backup.dropbox_enabled', '1');
        Http::fake([
            'api.dropboxapi.com/oauth2/token' => Http::response(['access_token' => 'token']),
            'content.dropboxapi.com/2/files/upload_session/*' => Http::response(['session_id' => 'abc']),
            'api.dropboxapi.com/2/files/list_folder' => Http::response(['entries' => [], 'has_more' => false]),
            'api.dropboxapi.com/2/files/delete_v2' => Http::response(['metadata' => []]),
        ]);
        artisan('otitbd:backup')->assertSuccessful();
        $backups = new DatabaseBackup;
        $run = $backups->state()->read()['history'][0];
        signInAsBackupAdmin();

        Livewire::test(BackupsPage::class)->call('deleteRun', $run['at'])->assertHasNoErrors();

        expect($backups->local()->list())->toBe([])
            ->and(Storage::disk('r2-backup')->exists('database/'.$run['file']))->toBeFalse()
            ->and($backups->state()->read()['history'])->toBe([]);
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/files/delete_v2')
            && $request['path'] === '/otitbd-backups/'.$run['file']);
    });

    it('removes the row of a failed run, which has no file', function () {
        $backups = new DatabaseBackup;
        $backups->state()->update(fn (array $data): array => ['history' => [
            ['by' => 'admin', 'status' => 'failed', 'message' => 'x', 'at' => '2026-12-14T09:00:04+00:00'],
            ['by' => 'schedule', 'status' => 'failed', 'message' => 'y', 'at' => '2026-12-14T08:00:04+00:00'],
        ]] + $data);
        signInAsBackupAdmin();
        get(route('admin.backups'))->assertOk()->assertSee(__('admin.backups.delete_confirm'));

        Livewire::test(BackupsPage::class)->call('deleteRun', '2026-12-14T09:00:04+00:00')->assertHasNoErrors();

        expect(array_column($backups->state()->read()['history'], 'message'))->toBe(['y']);
    });

    it('touches nothing for a row that is not in the history', function () {
        artisan('otitbd:backup')->assertSuccessful();
        signInAsBackupAdmin();

        Livewire::test(BackupsPage::class)->call('deleteRun', 'not-a-run')->assertHasErrors(['delete']);

        expect((new DatabaseBackup)->local()->list())->toHaveCount(1)
            ->and((new DatabaseBackup)->state()->read()['history'])->toHaveCount(1);
    });
});

describe('restoring', function () {
    it('refuses a name it did not write', function () {
        artisan('otitbd:backup-restore', ['file' => '../../.env'])->assertFailed();
    });

    it('does nothing unless the file name is typed again', function () {
        artisan('otitbd:backup')->assertSuccessful();
        $name = (new DatabaseBackup)->local()->list()[0]['name'];

        artisan('otitbd:backup-restore', ['file' => $name])
            ->expectsQuestion('Type the file name again to go ahead', 'yes')
            ->assertFailed();

        expect(User::query()->count())->toBe(0)
            ->and((new DatabaseBackup)->local()->list())->toHaveCount(1);
    });
});

describe('the admin page', function () {
    it('saves the schedule and the places to copy to', function () {
        signInAsBackupAdmin();
        saveR2ForBackups();

        Livewire::test(BackupsPage::class)
            ->set('enabled', true)
            ->set('frequency', '12')
            ->set('startHour', '২')
            ->set('r2Enabled', true)
            ->set('r2KeepDays', '60')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('admin.backups'));

        expect(Settings::get('backup.enabled'))->toBe('1')
            ->and(Settings::int('backup.frequency'))->toBe(12)
            ->and(Settings::int('backup.start_hour'))->toBe(2)
            ->and(Settings::int('backup.r2_keep_days'))->toBe(60);
    });

    it('refuses R2 or Dropbox before they are connected', function (string $field) {
        signInAsBackupAdmin();

        Livewire::test(BackupsPage::class)->set($field, true)->call('save')->assertHasErrors([$field]);
    })->with(['r2Enabled', 'dropboxEnabled']);

    it('rejects a bad hour, frequency or folder', function (string $field, string $value) {
        signInAsBackupAdmin();

        Livewire::test(BackupsPage::class)->set($field, $value)->call('save')->assertHasErrors([$field]);
    })->with([
        ['startHour', '24'],
        ['frequency', '1'],
        ['localKeepDays', '0'],
        ['dropboxFolder', 'no-slash'],
    ]);

    it('asks for a backup now', function () {
        signInAsBackupAdmin();

        Livewire::test(BackupsPage::class)->call('backupNow')->assertHasNoErrors();

        expect((new DatabaseBackup)->state()->read()['pending']['by'])->toBe('admin');
        Livewire::test(BackupsPage::class)->call('backupNow')->assertHasErrors(['backup']);
    });

    it('connects Dropbox and keeps its secrets encrypted', function () {
        signInAsBackupAdmin();
        Http::fake(['api.dropboxapi.com/oauth2/token' => Http::response(['refresh_token' => 'refresh-token-xyz'])]);

        Livewire::test(BackupsPage::class)
            ->set('dropboxAppKey', 'appkey123')
            ->set('dropboxAppSecret', 'appsecret456')
            ->call('saveDropboxApp')
            ->assertHasNoErrors()
            ->set('dropboxCode', 'the-code')
            ->call('connectDropbox')
            ->assertHasNoErrors();

        $stored = Setting::query()->pluck('value')->implode(' ');
        expect(str_contains($stored, 'appsecret456') || str_contains($stored, 'refresh-token-xyz'))->toBeFalse();
        get(route('admin.backups'))->assertOk()->assertSee(__('admin.backups.dropbox_is_connected'))->assertDontSee('appsecret456');
    });

    it('keeps everyone but admins out', function () {
        get(route('admin.backups'))->assertRedirect(route('login'));

        actingAs(User::factory()->create());
        get(route('admin.backups'))->assertForbidden();
        Livewire::test(BackupsPage::class)->assertForbidden();
    });
});
