<?php

use App\Enums\DatePrecision;
use App\Models\District;
use App\Models\Memorial;
use Illuminate\Database\Eloquent\Factories\Factory;

use function Pest\Laravel\get;
use function Pest\Laravel\travelTo;
use function Pest\Laravel\withSession;

/** The factory's person died on 14 March 2019; the home page is opened on that day in Dhaka. */
beforeEach(function () {
    travelTo(Carbon\Carbon::parse('2026-03-14 10:00', 'Asia/Dhaka'));
});

it('shows the home page in Bangla with Bengali numerals', function () {
    Memorial::factory()->create(['show_on_anniversary' => true]);

    get(route('home'))
        ->assertOk()
        ->assertSee('<html lang="bn"', false)
        ->assertSeeText('যাঁরা চলে গেছেন, তাঁদের গল্প থাকুক')
        ->assertSeeText('আজ স্মরণে')
        ->assertSeeText('সম্প্রতি যুক্ত স্মৃতিঘর')
        ->assertSeeText('১৯৪৮ – ২০১৯')
        ->assertDontSeeText('1948 – 2019');
});

it('offers a standalone installation covering the whole site', function () {
    get(route('home'))->assertOk()
        ->assertSee('rel="manifest" href="/manifest.json"', false)
        ->assertSee('hidden data-install-banner', false);

    $manifest = json_decode(file_get_contents(public_path('manifest.json')), true, flags: JSON_THROW_ON_ERROR);
    expect($manifest)->toMatchArray(['id' => '/', 'scope' => '/', 'start_url' => '/', 'display' => 'standalone']);
    expect(array_column($manifest['icons'], 'sizes'))->toContain('192x192', '512x512');
    foreach ($manifest['icons'] as $icon) {
        [$width, $height] = getimagesize(public_path($icon['src']));
        expect($icon['sizes'])->toBe($width.'x'.$height);
    }
});

it('labels every area filter', function () {
    get(route('home'))
        ->assertSee('<label for="filter-district"', false)
        ->assertSee('<label for="filter-upazila"', false)
        ->assertSee('<label for="filter-union"', false)
        ->assertSee('<label for="filter-village"', false);
});

it('shows the home page in English when chosen', function () {
    Memorial::factory()->create(['show_on_anniversary' => true]);

    withSession(['locale' => 'en'])
        ->get(route('home'))
        ->assertOk()
        ->assertSee('<html lang="en"', false)
        ->assertSeeText('Remembered today')
        ->assertSeeText('1948 – 2019');
});

it('shows a quiet message on a day with no anniversaries', function () {
    $html = view('home', ['today' => [], 'recent' => [], 'notable' => [], 'districts' => []])->render();

    expect($html)
        ->toContain('আজ কারও জন্মবার্ষিকী বা মৃত্যুবার্ষিকী এখানে নেই')
        ->toContain('পরিবার প্রকাশ্যে দেখাতে সম্মতি দিলে তবেই এখানে দেখানো হয়।');

    expect(str_contains($html, 'রহিমা খাতুন'))->toBeFalse();
});

it('links each featured district to search by its id, so the filter applies', function () {
    $cumilla = District::factory()->create(['slug' => 'cumilla', 'name_bn' => 'কুমিল্লা']);
    $barishal = District::factory()->create(['slug' => 'barishal', 'name_bn' => 'বরিশাল']);

    get(route('home'))->assertOk()
        ->assertSeeInOrder(['বরিশাল', 'কুমিল্লা'])
        ->assertSee(route('search', ['district' => $cumilla->id]), false)
        ->assertSee(route('search', ['district' => $barishal->id]), false);
});

it('shows a public page in "আজ স্মরণে" on its death anniversary when the family chose it', function () {
    Memorial::factory()->create(['name_bn' => 'মৃত্যুদিনের মানুষ', 'show_on_anniversary' => true]);
    Memorial::factory()->create([
        'name_bn' => 'জন্মদিনের মানুষ', 'show_on_anniversary' => true,
        'birth_date' => '1950-03-14', 'birth_precision' => DatePrecision::Day, 'death_date' => '2010-07-01',
    ]);

    get(route('home'))->assertOk()
        ->assertSeeText('মৃত্যুদিনের মানুষ')
        ->assertSeeText('জন্মদিনের মানুষ')
        ->assertSeeText('মৃত্যুবার্ষিকী')
        ->assertSeeText('জন্মবার্ষিকী')
        ->assertDontSeeText('আজ কারও জন্মবার্ষিকী বা মৃত্যুবার্ষিকী এখানে নেই');
});

it('keeps out of "আজ স্মরণে" every page that is not public, not chosen, or not on this day', function (Factory $factory) {
    $factory->create(['name_bn' => 'গোপন মানুষ']);

    // The quiet message shows only when nobody is remembered today. Public pages may still be in "recently added".
    get(route('home'))->assertOk()
        ->assertSeeText('আজ কারও জন্মবার্ষিকী বা মৃত্যুবার্ষিকী এখানে নেই');
})->with([
    'family only' => fn () => Memorial::factory()->familyOnly()->state(['show_on_anniversary' => true]),
    'link only' => fn () => Memorial::factory()->linkOnly()->state(['show_on_anniversary' => true]),
    'family did not choose it' => fn () => Memorial::factory()->state(['show_on_anniversary' => false]),
    'living, no consent' => fn () => Memorial::factory()->living()->state([
        'show_on_anniversary' => true, 'birth_date' => '1960-03-14', 'birth_precision' => DatePrecision::Day,
    ]),
    'only the year is known' => fn () => Memorial::factory()->state([
        'show_on_anniversary' => true, 'death_precision' => DatePrecision::Year,
    ]),
    'another day' => fn () => Memorial::factory()->state([
        'show_on_anniversary' => true, 'death_date' => '2019-03-15',
    ]),
]);

it('remembers 29 February on 28 February in a year without it', function () {
    travelTo(Carbon\Carbon::parse('2027-02-28 10:00', 'Asia/Dhaka'));
    Memorial::factory()->create(['name_bn' => 'লিপ ইয়ারের মানুষ', 'show_on_anniversary' => true, 'death_date' => '2016-02-29']);

    get(route('home'))->assertOk()->assertSeeText('লিপ ইয়ারের মানুষ');
});

it('lists only pages anyone may find as recently added', function () {
    Memorial::factory()->create(['name_bn' => 'খোলা পাতা']);
    Memorial::factory()->familyOnly()->create(['name_bn' => 'পরিবারের পাতা']);
    Memorial::factory()->linkOnly()->create(['name_bn' => 'লিংকের পাতা']);
    Memorial::factory()->living()->create(['name_bn' => 'জীবিত মানুষ', 'visibility' => 'public']);

    get(route('home'))->assertOk()
        ->assertSeeText('সম্প্রতি যুক্ত স্মৃতিঘর')
        ->assertSeeText('খোলা পাতা')
        ->assertDontSeeText('পরিবারের পাতা')
        ->assertDontSeeText('লিংকের পাতা')
        ->assertDontSeeText('জীবিত মানুষ');
});

it('shows no invented people when there are no pages', function () {
    get(route('home'))->assertOk()
        ->assertDontSeeText('রহিমা খাতুন')
        ->assertDontSeeText('সম্প্রতি যুক্ত স্মৃতিঘর')
        ->assertSeeText('আজ কারও জন্মবার্ষিকী বা মৃত্যুবার্ষিকী এখানে নেই');
});
