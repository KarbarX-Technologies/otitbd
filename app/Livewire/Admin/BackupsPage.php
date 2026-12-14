<?php

namespace App\Livewire\Admin;

use App\Support\Backup\BackupSchedule;
use App\Support\Backup\BackupSettings;
use App\Support\Backup\DatabaseBackup;
use App\Support\Backup\Dropbox;
use App\Support\Numerals;
use App\Support\R2;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Component;
use Throwable;

/**
 * An admin sets when the database is backed up and where copies go (the server, the private
 * R2 bucket, Dropbox), connects Dropbox, asks for a backup now, and sees recent runs.
 * Restoring is not here: only from the server command line.
 */
class BackupsPage extends Component
{
    public bool $enabled = false;

    public string $frequency = '24';

    public string $startHour = '3';

    public string $localKeepDays = '3';

    public bool $r2Enabled = false;

    public string $r2KeepDays = '30';

    public bool $dropboxEnabled = false;

    public string $dropboxKeepDays = '30';

    public string $dropboxFolder = '/otitbd-backups';

    public string $dropboxAppKey = '';

    public string $dropboxAppSecret = '';

    public string $dropboxCode = '';

    public function mount(): void
    {
        Gate::authorize('admin');

        $settings = BackupSettings::all();
        $this->enabled = $settings['enabled'];
        $this->frequency = (string) $settings['frequency'];
        $this->startHour = (string) $settings['start_hour'];
        $this->localKeepDays = (string) $settings['local_keep_days'];
        $this->r2Enabled = $settings['r2_enabled'];
        $this->r2KeepDays = (string) $settings['r2_keep_days'];
        $this->dropboxEnabled = $settings['dropbox_enabled'];
        $this->dropboxKeepDays = (string) $settings['dropbox_keep_days'];
        $this->dropboxFolder = $settings['dropbox_folder'];
        $this->dropboxAppKey = BackupSettings::dropboxAppKey();
    }

    public function save(): void
    {
        Gate::authorize('admin');

        foreach (['startHour', 'localKeepDays', 'r2KeepDays', 'dropboxKeepDays'] as $number) {
            $this->{$number} = Numerals::toWestern(trim($this->{$number}));
        }
        $this->validate([
            'frequency' => ['required', Rule::in(array_map('strval', BackupSchedule::FREQUENCIES))],
            'startHour' => ['required', 'integer', 'between:0,23'],
            'localKeepDays' => ['required', 'integer', 'between:1,3650'],
            'r2KeepDays' => ['required', 'integer', 'between:1,3650'],
            'dropboxKeepDays' => ['required', 'integer', 'between:1,3650'],
            'dropboxFolder' => ['required', 'string', 'max:100', 'regex:/\A\/[A-Za-z0-9_\/-]+\z/'],
        ], [
            'frequency.*' => __('admin.backups.frequency_invalid'),
            'startHour.*' => __('admin.backups.hour_invalid'),
            '*KeepDays.*' => __('admin.backups.keep_invalid'),
            'dropboxFolder.*' => __('admin.backups.folder_invalid'),
        ]);

        if ($this->r2Enabled && ! R2::configured()) {
            throw ValidationException::withMessages(['r2Enabled' => __('admin.backups.r2_not_set')]);
        }
        if ($this->dropboxEnabled && ! BackupSettings::dropboxConnected()) {
            throw ValidationException::withMessages(['dropboxEnabled' => __('admin.backups.dropbox_not_set')]);
        }

        Settings::set('backup.enabled', $this->enabled ? '1' : '0');
        Settings::set('backup.frequency', (int) $this->frequency);
        Settings::set('backup.start_hour', (int) $this->startHour);
        Settings::set('backup.local_keep_days', (int) $this->localKeepDays);
        Settings::set('backup.r2_enabled', $this->r2Enabled ? '1' : '0');
        Settings::set('backup.r2_keep_days', (int) $this->r2KeepDays);
        Settings::set('backup.dropbox_enabled', $this->dropboxEnabled ? '1' : '0');
        Settings::set('backup.dropbox_keep_days', (int) $this->dropboxKeepDays);
        Settings::set('backup.dropbox_folder', rtrim($this->dropboxFolder, '/'));

        session()->flash('status', __('admin.backups.saved'));
        $this->redirectRoute('admin.backups');
    }

    /** Ask the scheduler for a backup within the next minute. */
    public function backupNow(DatabaseBackup $backups): void
    {
        Gate::authorize('admin');

        if (! $backups->state()->request(['by' => 'admin'])) {
            $this->addError('backup', __('admin.backups.busy'));

            return;
        }

        session()->flash('status', __('admin.backups.requested'));
        $this->redirectRoute('admin.backups');
    }

    /** Delete one run: its file on the server, in R2 and in Dropbox, and its row. */
    public function deleteRun(DatabaseBackup $backups, string $at): void
    {
        Gate::authorize('admin');

        try {
            $errors = $backups->deleteRun($at);
        } catch (Throwable) {
            $this->addError('delete', __('admin.backups.delete_unknown'));

            return;
        }

        session()->flash('status', $errors === [] ? __('admin.backups.deleted') : __('admin.backups.deleted_with_errors', ['errors' => implode(' | ', $errors)]));
        $this->redirectRoute('admin.backups');
    }

    /** Step 1: save the Dropbox app's key and secret, then the admin opens the link. */
    public function saveDropboxApp(): void
    {
        Gate::authorize('admin');

        $this->validate([
            'dropboxAppKey' => ['required', 'string', 'max:100', 'regex:/\A[a-z0-9]+\z/i'],
            'dropboxAppSecret' => ['required', 'string', 'max:100', 'regex:/\A[a-z0-9]+\z/i'],
        ], ['dropboxAppKey.*' => __('admin.backups.dropbox_app_invalid'), 'dropboxAppSecret.*' => __('admin.backups.dropbox_app_invalid')]);

        Settings::set('backup.dropbox_app_key', $this->dropboxAppKey);
        Settings::setSecret('backup.dropbox_app_secret', $this->dropboxAppSecret);
        Settings::set('backup.dropbox_refresh_token', '');
        $this->dropboxAppSecret = '';
    }

    /** Step 2: the code Dropbox showed becomes a lasting connection. */
    public function connectDropbox(): void
    {
        Gate::authorize('admin');

        $this->validate(['dropboxCode' => ['required', 'string', 'max:200']], ['dropboxCode.*' => __('admin.backups.dropbox_code_invalid')]);

        try {
            $token = Dropbox::exchangeCode(BackupSettings::dropboxAppKey(), BackupSettings::dropboxAppSecret(), trim($this->dropboxCode));
        } catch (Throwable $e) {
            throw ValidationException::withMessages(['dropboxCode' => Str::limit($e->getMessage(), 200)]);
        }

        Settings::setSecret('backup.dropbox_refresh_token', $token);
        session()->flash('status', __('admin.backups.dropbox_connected'));
        $this->redirectRoute('admin.backups');
    }

    public function disconnectDropbox(): void
    {
        Gate::authorize('admin');

        foreach (['backup.dropbox_app_key', 'backup.dropbox_app_secret', 'backup.dropbox_refresh_token', 'backup.dropbox_enabled'] as $key) {
            Settings::set($key, '');
        }

        session()->flash('status', __('admin.backups.dropbox_disconnected'));
        $this->redirectRoute('admin.backups');
    }

    public function render(DatabaseBackup $backups): View
    {
        $settings = BackupSettings::all();
        $state = $backups->state()->read();

        return view('livewire.admin.backups-page', [
            'frequencies' => BackupSchedule::FREQUENCIES,
            'r2Configured' => R2::configured(),
            'dropboxConnected' => BackupSettings::dropboxConnected(),
            'dropboxAuthorizeUrl' => BackupSettings::dropboxAppKey() !== '' && BackupSettings::dropboxAppSecret() !== '' ? Dropbox::authorizeUrl(BackupSettings::dropboxAppKey()) : null,
            'next' => $settings['enabled'] ? BackupSchedule::next(CarbonImmutable::now(), $settings['frequency'], $settings['start_hour'])->setTimezone((string) config('app.display_timezone')) : null,
            'busy' => $state['pending'] !== null || $state['running'] !== null,
            'history' => $state['history'],
            'localFiles' => $backups->local()->list(),
        ]);
    }
}
