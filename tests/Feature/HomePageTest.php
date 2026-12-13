<?php

use App\Models\District;

use function Pest\Laravel\get;
use function Pest\Laravel\withSession;

it('shows the home page in Bangla with Bengali numerals', function () {
    get(route('home'))
        ->assertOk()
        ->assertSee('<html lang="bn"', false)
        ->assertSeeText('যাঁরা চলে গেছেন, তাঁদের গল্প থাকুক')
        ->assertSeeText('আজ স্মরণে')
        ->assertSeeText('সম্প্রতি যুক্ত স্মৃতিঘর')
        ->assertSeeText('১৯৪৮ – ২০১৯')
        ->assertDontSeeText('1948 – 2019');
});

it('labels every area filter', function () {
    get(route('home'))
        ->assertSee('<label for="filter-district"', false)
        ->assertSee('<label for="filter-upazila"', false)
        ->assertSee('<label for="filter-union"', false)
        ->assertSee('<label for="filter-village"', false);
});

it('shows the home page in English when chosen', function () {
    withSession(['locale' => 'en'])
        ->get(route('home'))
        ->assertOk()
        ->assertSee('<html lang="en"', false)
        ->assertSeeText('Remembered today')
        ->assertSeeText('1948 – 2019');
});

it('shows a quiet message on a day with no anniversaries', function () {
    $html = view('home', ['today' => [], 'recent' => [], 'districts' => []])->render();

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
