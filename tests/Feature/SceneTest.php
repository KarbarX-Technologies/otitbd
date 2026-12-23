<?php

use App\Models\Memorial;
use App\Models\User;
use App\Support\NotableSection;
use App\Support\Scene;
use App\Support\Weather;
use Carbon\Carbon;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\travelTo;
use function Pest\Laravel\withSession;

function sceneAt(string $dhakaTime): Scene
{
    travelTo(Carbon::parse($dhakaTime, 'Asia/Dhaka'));

    return Scene::current();
}

it('follows the real sunrise and sunset, winter and summer', function (string $time, string $theme) {
    expect(sceneAt($time)->theme)->toBe($theme);
})->with([
    // 23 December: sunrise about 6:36, sunset about 17:18.
    'winter, before first light' => ['2026-12-23 05:50', 'night'],
    'winter, first light' => ['2026-12-23 06:10', 'dawn'],
    'winter, morning' => ['2026-12-23 07:45', 'day'],
    'winter, late afternoon' => ['2026-12-23 16:20', 'dusk'],
    'winter, evening' => ['2026-12-23 18:00', 'night'],
    // 21 June: sunrise about 5:13, sunset about 18:46.
    'summer, first light' => ['2026-06-21 05:00', 'dawn'],
    'summer, morning' => ['2026-06-21 06:30', 'day'],
    'summer, 5 pm is still day' => ['2026-06-21 17:00', 'day'],
    'summer, sunset' => ['2026-06-21 18:30', 'dusk'],
    'summer, night' => ['2026-06-21 19:30', 'night'],
    'just after midnight' => ['2026-06-21 00:05', 'night'],
]);

it('uses the stored sunrise and sunset only on the day they belong to', function () {
    travelTo(Carbon::parse('2026-12-23 12:00', 'Asia/Dhaka'));
    $odd = ['sunrise' => Carbon::parse('2026-12-23 11:30', 'Asia/Dhaka')->timestamp, 'sunset' => Carbon::parse('2026-12-23 17:18', 'Asia/Dhaka')->timestamp];
    Weather::store(['weather' => 'clear', 'wind' => 'light', 'temperature' => 20, ...$odd]);

    expect(Scene::current()->theme)->toBe('dawn');

    $yesterday = array_map(fn (int $time): int => $time - 86400, $odd);
    Weather::store(['weather' => 'clear', 'wind' => 'light', 'temperature' => 20, ...$yesterday]);

    expect(Scene::current()->theme)->toBe('day');
});

it('knows when an open page should change its theme', function () {
    $changes = sceneAt('2026-12-23 12:00')->changes();

    expect(array_column($changes, 'theme'))->toBe(['dusk', 'night', 'dawn', 'day'])
        ->and($changes[0]['at'])->toBeGreaterThan(now()->timestamp)
        ->and($changes[2]['at'])->toBeGreaterThan($changes[1]['at']);
});

it('moves the sun by day and the moon by night across the sky', function (string $time, float $progress) {
    expect(sceneAt($time)->progress)->toEqualWithDelta($progress, 0.02);
})->with([
    'before sunrise the sun waits at the edge' => ['2026-12-23 06:10', 0.0],
    'noon' => ['2026-12-23 11:57', 0.5],
    'after sunset the sun waits at the other edge' => ['2026-12-23 17:30', 1.0],
    'the moon, early evening' => ['2026-12-23 18:00', 0.05],
    'the moon, middle of the night' => ['2026-12-23 23:57', 0.5],
    'the moon, before first light' => ['2026-12-24 05:50', 0.94],
]);

it('tells an open page how the moon moves on, also after the next theme change', function () {
    $scene = sceneAt('2026-12-23 23:30');
    $night = collect($scene->changes())->firstWhere('theme', 'night');
    $dawn = $scene->changes()[0];

    expect($scene->crossing[0])->toBeLessThan(now()->timestamp)
        ->and($scene->crossing[1])->toBeGreaterThan(now()->timestamp)
        ->and($dawn['theme'])->toBe('dawn')
        ->and($dawn['crossing'][0])->toEqualWithDelta($scene->crossing[1], 120)
        ->and($night['crossing'][0])->toBeLessThan($night['at'])
        ->and($night['crossing'][1])->toBeGreaterThan($night['at']);
});

it('computes the moon phase from the date', function (string $utc, float $phase) {
    travelTo(Carbon::parse($utc, 'UTC'));

    $difference = abs(Scene::current()->moon - $phase);
    expect(min($difference, 1 - $difference))->toBeLessThan(0.03);
})->with([
    'new moon, January 2000' => ['2000-01-06 18:14', 0.0],
    'full moon, December 2026' => ['2026-12-24 01:28', 0.5],
    'new moon, December 2026' => ['2026-12-09 00:52', 0.0],
]);

it('puts the theme on the page in the first HTML, so nothing flashes', function () {
    travelTo(Carbon::parse('2026-12-23 21:00', 'Asia/Dhaka'));

    get(route('home'))->assertOk()->assertSee('data-theme="night"', false);
});

it('shows the weather with Bengali numerals and credits the source', function () {
    travelTo(Carbon::parse('2026-12-23 12:00', 'Asia/Dhaka'));
    Weather::store(['weather' => 'fog', 'wind' => 'still', 'temperature' => 21, 'sunrise' => 0, 'sunset' => 0]);

    get(route('home'))->assertOk()
        ->assertSee('data-weather="fog"', false)
        ->assertSee('data-wind="still"', false)
        ->assertSeeText('কুয়াশা')
        ->assertSeeText('২১°')
        ->assertDontSeeText('নমুনা')
        ->assertSeeText('Weather data by Open-Meteo.com');

    withSession(['locale' => 'en'])->get(route('home'))->assertSeeText('21°')->assertSeeText('Fog');
});

it('hides the weather words when there is no recent weather', function () {
    travelTo(Carbon::parse('2026-12-23 12:00', 'Asia/Dhaka'));
    Weather::store(['weather' => 'rain', 'wind' => 'windy', 'temperature' => 21, 'sunrise' => 0, 'sunset' => 0]);
    travelTo(now()->addMinutes(121));

    get(route('home'))->assertOk()
        ->assertSee('data-weather="clear"', false)
        ->assertSee('data-wind="light"', false)
        ->assertDontSeeText('বৃষ্টি')
        ->assertDontSeeText('পরিষ্কার আকাশ')
        ->assertDontSeeText('°');
});

it('forces a scene from the address off the live site only', function () {
    travelTo(Carbon::parse('2026-12-23 12:00', 'Asia/Dhaka'));
    $address = route('home', ['theme' => 'night', 'weather' => 'rain', 'wind' => 'windy']);

    get($address)->assertSee('data-theme="night"', false)->assertSee('data-weather="rain"', false)->assertSee('data-wind="windy"', false);
    get(route('home', ['theme' => 'x"><script>']))->assertSee('data-theme="day"', false);

    app()->detectEnvironment(fn (): string => 'production');
    get($address)->assertSee('data-theme="day"', false)->assertSee('data-weather="clear"', false)->assertSee('data-wind="light"', false);
});

it('gives each kind of page its own amount of scene', function (string $route, string $mood) {
    NotableSection::setEnabled(true);

    get(route($route))->assertOk()
        ->assertSee('data-mood="'.$mood.'"', false)
        ->assertSee('data-theme=', false)
        ->assertSeeText('Weather data by Open-Meteo.com');
})->with([
    'home, all of it' => ['home', 'full'],
    'about' => ['about', 'quiet'],
    'privacy' => ['privacy', 'quiet'],
    'districts' => ['districts.index', 'quiet'],
    'notable' => ['notable.index', 'quiet'],
    'search' => ['search', 'quiet'],
    'ledger' => ['ledger', 'quiet'],
    'contribute' => ['contribute', 'quiet'],
    'contact' => ['contact', 'quiet'],
    'login, nothing moves' => ['login', 'still'],
    'register, nothing moves' => ['register', 'still'],
]);

it('gives a memorial the calmest scene and its printed card none', function () {
    $memorial = Memorial::factory()->create(['visibility' => 'public']);

    get(route('memorials.show', $memorial))->assertOk()->assertSee('data-mood="calm"', false);
    get(route('memorials.card', $memorial))->assertOk()->assertDontSee('data-mood=', false);
});

it('keeps forms still on the account pages', function (string $route) {
    actingAs(User::factory()->create())->get(route($route))->assertOk()->assertSee('data-mood="still"', false);
})->with(['my.memorials', 'account.edit', 'memorials.create', 'my.heir']);

it('leaves the admin panel without a scene', function () {
    actingAs(User::factory()->create(['is_admin' => true]))->get(route('admin.dashboard'))->assertOk()
        ->assertDontSee('data-mood=', false)
        ->assertDontSeeText('Open-Meteo');
});
