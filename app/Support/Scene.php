<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/**
 * The home page's sky right now: part of the day (from the real sunrise and sunset),
 * moon phase and weather. Never calls the weather service; see FetchWeather.
 */
readonly class Scene
{
    public const THEMES = ['dawn', 'day', 'dusk', 'night'];

    private const LUNAR_MONTH_DAYS = 29.530588853;

    /** A new moon: 6 January 2000, 18:14 UTC. */
    private const NEW_MOON = 947182440;

    /**
     * @param  float  $progress  how far the sun (or the moon, at night) has crossed the sky, 0 to 1
     * @param  array{int, int}|null  $crossing  when that crossing starts and ends; null when the theme is forced
     * @param  float  $moon  0 new, 0.5 full, 1 new again
     * @param  int|null  $temperature  °C; null when there is no recent weather, and no weather words are shown
     * @param  bool  $forced  chosen in the address (never on the live site), so it does not follow the clock
     */
    private function __construct(
        public string $theme,
        public string $weather,
        public string $wind,
        public ?int $temperature,
        public float $progress,
        public ?array $crossing,
        public float $moon,
        public bool $forced,
    ) {}

    public static function current(): self
    {
        $now = now();
        $latest = Weather::latest();
        $theme = self::forced('theme', self::THEMES);
        [$from, $to] = self::crossingAt($now);

        return new self(
            theme: $theme ?? self::themeAt($now),
            weather: self::forced('weather', Weather::KINDS) ?? $latest['weather'] ?? 'clear',
            wind: self::forced('wind', Weather::WINDS) ?? $latest['wind'] ?? 'light',
            temperature: $latest['temperature'] ?? null,
            progress: $theme === null ? min(1.0, max(0.0, ($now->timestamp - $from) / ($to - $from))) : ['dawn' => 0.1, 'day' => 0.5, 'dusk' => 0.9, 'night' => 0.6][$theme],
            crossing: $theme === null ? [$from, $to] : null,
            moon: self::moonAt($now),
            forced: $theme !== null,
        );
    }

    /**
     * The next four theme changes, for a page left open.
     *
     * @return list<array{at: int, theme: string, words: string, crossing: array{int, int}}>
     */
    public function changes(): array
    {
        if ($this->forced) {
            return [];
        }

        $changes = [];
        foreach ([now(), now()->addDay()] as $day) {
            foreach (self::startsOn($day) as $theme => $at) {
                if ($at > now()->timestamp) {
                    $changes[] = [
                        'at' => $at,
                        'theme' => $theme,
                        'words' => self::wordsFor($theme, $this->moon),
                        'crossing' => self::crossingAt(Carbon::createFromTimestamp($at)),
                    ];
                }
            }
        }

        return array_slice($changes, 0, 4);
    }

    /** The part of the day in words, or a full moon night. */
    public function words(): string
    {
        return self::wordsFor($this->theme, $this->moon);
    }

    /** The colour at the top of the sky (--s0 in scene.css), for the phone's address bar. */
    public function skyColour(): string
    {
        return ['dawn' => '#b6bfe0', 'day' => '#a9d3e2', 'dusk' => '#9f9fcb', 'night' => '#050d1a'][$this->theme];
    }

    private static function wordsFor(string $theme, float $moon): string
    {
        return $theme === 'night' && abs($moon - 0.5) < 0.04 ? __('home.full_moon_night') : __("home.theme.$theme");
    }

    private static function themeAt(Carbon $time): string
    {
        $theme = 'night';
        foreach (self::startsOn($time) as $name => $at) {
            if ($time->timestamp >= $at) {
                $theme = $name;
            }
        }

        return $theme;
    }

    /**
     * The sun crosses the sky from sunrise to sunset, the moon from sunset to sunrise.
     * The moon keeps the sun's hours here, so every night has one; only its phase is real.
     *
     * @return array{int, int}
     */
    private static function crossingAt(Carbon $time): array
    {
        [$sunrise, $sunset] = self::sun($time);
        $night = 86400 - ($sunset - $sunrise);

        return match (true) {
            self::themeAt($time) !== 'night' => [$sunrise, $sunset],
            $time->timestamp > $sunset => [$sunset, $sunset + $night],
            default => [$sunrise - $night, $sunrise],
        };
    }

    private static function moonAt(Carbon $time): float
    {
        $moons = ($time->timestamp - self::NEW_MOON) / 86400 / self::LUNAR_MONTH_DAYS;

        return $moons - floor($moons);
    }

    /** @return array{dawn: int, day: int, dusk: int, night: int} when each theme begins on this Dhaka day */
    private static function startsOn(Carbon $day): array
    {
        [$sunrise, $sunset] = self::sun($day);

        return ['dawn' => $sunrise - 36 * 60, 'day' => $sunrise + 60 * 60, 'dusk' => $sunset - 66 * 60, 'night' => $sunset + 30 * 60];
    }

    /**
     * Sunrise and sunset of this Dhaka day: as stored with the weather, else calculated.
     *
     * @return array{int, int}
     */
    private static function sun(Carbon $day): array
    {
        $noon = $day->copy()->timezone(config('app.display_timezone'))->setTime(12, 0);
        $latest = Weather::latest();

        if ($latest !== null && $latest['sunrise'] < $latest['sunset'] && $noon->isSameDay(Carbon::createFromTimestamp($latest['sunrise'], $noon->timezone))) {
            return [$latest['sunrise'], $latest['sunset']];
        }

        $sun = date_sun_info($noon->timestamp, Weather::LATITUDE, Weather::LONGITUDE);

        return [(int) $sun['sunrise'], (int) $sun['sunset']];
    }

    /** @param list<string> $allowed */
    private static function forced(string $name, array $allowed): ?string
    {
        $value = app()->environment('local', 'testing') ? request()->query($name) : null;

        return in_array($value, $allowed, true) ? $value : null;
    }
}
