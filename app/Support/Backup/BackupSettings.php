<?php

namespace App\Support\Backup;

use App\Support\Settings;

/**
 * The backup settings an admin chose on Admin → ব্যাকআপ, with their defaults. Dropbox's
 * app secret and refresh token are stored encrypted.
 */
final class BackupSettings
{
    /**
     * @return array{enabled: bool, frequency: int, start_hour: int, local_keep_days: int, r2_enabled: bool, r2_keep_days: int, dropbox_enabled: bool, dropbox_keep_days: int, dropbox_folder: string}
     */
    public static function all(): array
    {
        return [
            'enabled' => Settings::get('backup.enabled') === '1',
            'frequency' => Settings::int('backup.frequency', 24),
            'start_hour' => Settings::int('backup.start_hour', 3),
            'local_keep_days' => Settings::int('backup.local_keep_days', 3),
            'r2_enabled' => Settings::get('backup.r2_enabled') === '1',
            'r2_keep_days' => Settings::int('backup.r2_keep_days', 30),
            'dropbox_enabled' => Settings::get('backup.dropbox_enabled') === '1',
            'dropbox_keep_days' => Settings::int('backup.dropbox_keep_days', 30),
            'dropbox_folder' => (string) Settings::get('backup.dropbox_folder', '/otitbd-backups'),
        ];
    }

    public static function dropboxAppKey(): string
    {
        return (string) Settings::get('backup.dropbox_app_key');
    }

    public static function dropboxAppSecret(): string
    {
        return (string) Settings::secret('backup.dropbox_app_secret');
    }

    public static function dropboxRefreshToken(): string
    {
        return (string) Settings::secret('backup.dropbox_refresh_token');
    }

    public static function dropboxConnected(): bool
    {
        return self::dropboxAppKey() !== '' && self::dropboxAppSecret() !== '' && self::dropboxRefreshToken() !== '';
    }
}
