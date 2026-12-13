<?php

namespace App\Support;

use App\Models\Setting;

/**
 * How large and how many photos and videos a page may have. Admins change these on the
 * admin panel; until they do, the defaults below apply.
 */
class MediaLimits
{
    /**
     * Each limit: its default and the range an admin may set.
     *
     * @var array<string, array{default: int, min: int, max: int}>
     */
    public const FIELDS = [
        'photo_max_mb' => ['default' => 20, 'min' => 1, 'max' => 50],
        'video_max_mb' => ['default' => 1000, 'min' => 1, 'max' => 2000],
        'video_max_minutes' => ['default' => 30, 'min' => 1, 'max' => 60],
        'photos_per_page' => ['default' => 300, 'min' => 1, 'max' => 2000],
        'videos_per_page' => ['default' => 20, 'min' => 1, 'max' => 500],
    ];

    private const PREFIX = 'media.';

    /** @return array<string, int> Every limit, by field name. */
    public static function all(): array
    {
        $saved = Setting::query()->where('key', 'like', self::PREFIX.'%')->pluck('value', 'key');

        $limits = [];
        foreach (self::FIELDS as $field => $rule) {
            $value = $saved->get(self::PREFIX.$field);
            $limits[$field] = is_numeric($value) ? (int) $value : $rule['default'];
        }

        return $limits;
    }

    /** @param array<string, int> $limits */
    public static function save(array $limits): void
    {
        foreach (array_intersect_key($limits, self::FIELDS) as $field => $value) {
            Setting::query()->updateOrCreate(['key' => self::PREFIX.$field], ['value' => (string) $value]);
        }
    }

    public static function photoMaxBytes(): int
    {
        return self::all()['photo_max_mb'] * 1024 * 1024;
    }

    public static function videoMaxBytes(): int
    {
        return self::all()['video_max_mb'] * 1024 * 1024;
    }

    public static function videoMaxSeconds(): int
    {
        return self::all()['video_max_minutes'] * 60;
    }

    public static function photosPerPage(): int
    {
        return self::all()['photos_per_page'];
    }

    public static function videosPerPage(): int
    {
        return self::all()['videos_per_page'];
    }
}
