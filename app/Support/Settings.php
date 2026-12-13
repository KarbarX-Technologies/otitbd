<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/**
 * Values an admin sets on the admin panel. Secrets (passwords, API keys) are stored
 * encrypted with the app key and never shown back on any page.
 */
class Settings
{
    public static function get(string $key, ?string $default = null): ?string
    {
        return Setting::query()->find($key)->value ?? $default;
    }

    public static function int(string $key, int $default = 0): int
    {
        $value = self::get($key);

        return is_numeric($value) ? (int) $value : $default;
    }

    public static function set(string $key, string|int $value): void
    {
        Setting::query()->updateOrCreate(['key' => $key], ['value' => (string) $value]);
    }

    /** The decrypted secret, or null when none is saved or it cannot be read. */
    public static function secret(string $key): ?string
    {
        $value = self::get($key);
        if ($value === null || $value === '') {
            return null;
        }

        try {
            return Crypt::decryptString($value);
        } catch (DecryptException) {
            return null;
        }
    }

    public static function setSecret(string $key, string $value): void
    {
        self::set($key, Crypt::encryptString($value));
    }
}
