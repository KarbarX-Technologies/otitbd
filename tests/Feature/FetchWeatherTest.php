<?php

use App\Support\Weather;
use Carbon\Carbon;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

use function Pest\Laravel\artisan;
use function Pest\Laravel\get;
use function Pest\Laravel\travelTo;

beforeEach(function () {
    Http::preventStrayRequests();
    travelTo(Carbon::parse('2026-12-23 12:00', 'Asia/Dhaka'));
});

/** @return array<string, mixed> */
function openMeteo(int $code = 0, int $cloud = 0, float $wind = 10, float $temperature = 20.6): array
{
    return [
        'current' => ['weather_code' => $code, 'cloud_cover' => $cloud, 'temperature_2m' => $temperature, 'wind_speed_10m' => $wind],
        'daily' => ['sunrise' => ['2026-12-23T06:36'], 'sunset' => ['2026-12-23T17:18']],
    ];
}

it('stores the weather of one fixed place', function () {
    Http::fake(['api.open-meteo.com/*' => Http::response(openMeteo(code: 45, wind: 3.6))]);

    artisan('otitbd:fetch-weather')->assertSuccessful();

    expect(Weather::latest())->toBe([
        'weather' => 'fog', 'wind' => 'still', 'temperature' => 21,
        'sunrise' => Carbon::parse('2026-12-23 06:36', 'Asia/Dhaka')->timestamp,
        'sunset' => Carbon::parse('2026-12-23 17:18', 'Asia/Dhaka')->timestamp,
    ]);
    Http::assertSent(fn (Request $request): bool => $request['latitude'] == 23.2 && $request['longitude'] == 90.35);
});

it('sorts weather codes and cloud cover into four kinds', function (int $code, int $cloud, string $weather) {
    expect(Weather::kind($code, $cloud))->toBe($weather);
})->with([
    'clear' => [0, 5, 'clear'],
    'a few clouds' => [2, 40, 'clear'],
    'overcast' => [3, 100, 'clouds'],
    'cloudy by cover' => [2, 75, 'clouds'],
    'fog' => [45, 100, 'fog'],
    'drizzle' => [51, 100, 'rain'],
    'showers' => [80, 90, 'rain'],
    'thunderstorm' => [95, 100, 'rain'],
]);

it('sorts wind speed into three kinds', function (float $speed, string $wind) {
    expect(Weather::wind($speed))->toBe($wind);
})->with([[0, 'still'], [4.9, 'still'], [5, 'light'], [19.9, 'light'], [20, 'windy']]);

it('keeps the last weather when the service fails or answers nonsense', function (Closure $answer) {
    $before = ['weather' => 'rain', 'wind' => 'windy', 'temperature' => 30, 'sunrise' => 1, 'sunset' => 2];
    Weather::store($before);
    Http::fake(['api.open-meteo.com/*' => $answer]);

    artisan('otitbd:fetch-weather')->assertFailed();

    expect(Weather::latest())->toBe($before);
})->with([
    'server error' => [fn () => Http::response('', 500)],
    'no connection' => [fn (Request $request) => Http::failedConnection()($request)],
    'missing values' => [fn () => Http::response(['current' => []])],
    'not JSON' => [fn () => Http::response('<html>')],
]);

it('is never asked for while a page loads', function () {
    Http::fake();

    get(route('home'))->assertOk();

    Http::assertNothingSent();
});

it('runs every 30 minutes', function () {
    $event = collect(app(Schedule::class)->events())->first(fn ($event): bool => str_contains((string) $event->command, 'otitbd:fetch-weather'));

    expect($event?->expression)->toBe('*/30 * * * *');
});
