<?php

namespace App\Support;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;

/**
 * The Cloudflare R2 connection an admin saved on Admin → ইন্টিগ্রেশন: one account and key,
 * two buckets. The media bucket is public through the media domain (photos and videos);
 * the backup bucket is private (database backups) and must never be the media bucket.
 */
class R2
{
    /** Where R2::fake() keeps its stand-in buckets; the container is fresh for every test. */
    private const FAKES = 'r2.fakes';

    /**
     * The saved connection, or null while any part is missing.
     *
     * @return array{account: string, key: string, secret: string, media_bucket: string, public_url: string, backup_bucket: string}|null
     */
    public static function settings(): ?array
    {
        $settings = [
            'account' => (string) Settings::get('r2.account'),
            'key' => (string) Settings::secret('r2.key'),
            'secret' => (string) Settings::secret('r2.secret'),
            'media_bucket' => (string) Settings::get('r2.media_bucket'),
            'public_url' => rtrim((string) Settings::get('r2.public_url'), '/'),
            'backup_bucket' => (string) Settings::get('r2.backup_bucket'),
        ];

        return in_array('', $settings, true) ? null : $settings;
    }

    public static function configured(): bool
    {
        return self::settings() !== null;
    }

    /** The public media bucket, or null until the connection is saved. */
    public static function media(): ?Filesystem
    {
        return self::disk('media');
    }

    /** The private backup bucket, or null until the connection is saved. */
    public static function backups(): ?Filesystem
    {
        return self::disk('backup');
    }

    /** Use local stand-ins for both buckets (tests). */
    public static function fake(): void
    {
        app()->instance(self::FAKES, ['media' => Storage::fake('r2-media'), 'backup' => Storage::fake('r2-backup')]);
    }

    private static function disk(string $which): ?Filesystem
    {
        if (app()->bound(self::FAKES)) {
            return app(self::FAKES)[$which];
        }

        $settings = self::settings();
        if ($settings === null) {
            return null;
        }

        return Storage::build([
            'driver' => 's3',
            'key' => $settings['key'],
            'secret' => $settings['secret'],
            'region' => 'auto',
            'bucket' => $which === 'media' ? $settings['media_bucket'] : $settings['backup_bucket'],
            'endpoint' => 'https://'.$settings['account'].'.r2.cloudflarestorage.com',
            'url' => $which === 'media' ? $settings['public_url'] : null,
            'use_path_style_endpoint' => true,
            'throw' => true,
            'report' => false,
        ]);
    }
}
