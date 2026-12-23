<?php

namespace App\Console\Commands;

use App\Support\Weather;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

/**
 * Stores the current weather for the home page's scene (Open-Meteo, CC BY 4.0, free for
 * non-commercial use). When it fails, the last weather stays until it is too old to show.
 */
#[Signature('otitbd:fetch-weather')]
#[Description('Store the current weather, sunrise and sunset for the home page')]
class FetchWeather extends Command
{
    public function handle(): int
    {
        $timezone = config('app.display_timezone');

        try {
            $answer = Http::timeout(10)->get('https://api.open-meteo.com/v1/forecast', [
                'latitude' => Weather::LATITUDE,
                'longitude' => Weather::LONGITUDE,
                'current' => 'weather_code,cloud_cover,temperature_2m,wind_speed_10m',
                'daily' => 'sunrise,sunset',
                'timezone' => $timezone,
                'forecast_days' => 1,
            ]);
        } catch (ConnectionException) {
            $this->error('The weather service could not be reached.');

            return self::FAILURE;
        }

        $code = $answer->json('current.weather_code');
        $cloud = $answer->json('current.cloud_cover');
        $temperature = $answer->json('current.temperature_2m');
        $wind = $answer->json('current.wind_speed_10m');
        $sunrise = $answer->json('daily.sunrise.0');
        $sunset = $answer->json('daily.sunset.0');

        if (! $answer->successful() || ! is_numeric($code) || ! is_numeric($cloud) || ! is_numeric($temperature) || ! is_numeric($wind)
            || ! is_string($sunrise) || ! is_string($sunset)) {
            $this->error("The weather service gave no usable answer (HTTP {$answer->status()}).");

            return self::FAILURE;
        }

        Weather::store([
            'weather' => Weather::kind((int) $code, (int) $cloud),
            'wind' => Weather::wind((float) $wind),
            'temperature' => (int) round((float) $temperature),
            'sunrise' => (int) Carbon::parse($sunrise, $timezone)->timestamp,
            'sunset' => (int) Carbon::parse($sunset, $timezone)->timestamp,
        ]);

        $this->info('Weather stored.');

        return self::SUCCESS;
    }
}
