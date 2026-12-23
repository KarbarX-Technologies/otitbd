<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;

/**
 * The latest weather for the home page's scene, stored by `otitbd:fetch-weather`.
 * One fixed place (Shariatpur); it has nothing to do with where a visitor is.
 *
 * @phpstan-type Reading array{weather: string, wind: string, temperature: int, sunrise: int, sunset: int}
 */
class Weather
{
    public const LATITUDE = 23.2;

    public const LONGITUDE = 90.35;

    public const KINDS = ['clear', 'clouds', 'fog', 'rain'];

    public const WINDS = ['still', 'light', 'windy'];

    private const KEY = 'weather.latest';

    /** Older weather than this is not shown. */
    private const KEEP_MINUTES = 120;

    /** @param Reading $reading */
    public static function store(array $reading): void
    {
        Cache::put(self::KEY, $reading, now()->addMinutes(self::KEEP_MINUTES));
    }

    /** @return Reading|null */
    public static function latest(): ?array
    {
        return Cache::get(self::KEY);
    }

    /** WMO weather code and cloud cover (%) to one of KINDS. */
    public static function kind(int $code, int $cloudCover): string
    {
        return match (true) {
            $code >= 51 => 'rain',
            $code >= 45 => 'fog',
            $code === 3 || $cloudCover >= 60 => 'clouds',
            default => 'clear',
        };
    }

    /** Wind speed in km/h to one of WINDS. */
    public static function wind(float $speed): string
    {
        return match (true) {
            $speed < 5 => 'still',
            $speed < 20 => 'light',
            default => 'windy',
        };
    }
}
