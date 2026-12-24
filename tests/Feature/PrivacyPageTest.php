<?php

use function Pest\Laravel\get;
use function Pest\Laravel\withSession;

it('opens for everyone in Bangla, dated in Bengali numerals, with a contact link', function () {
    get(route('privacy'))->assertOk()
        ->assertSee('<html lang="bn"', false)
        ->assertSeeText('গোপনীয়তা')
        ->assertSeeText('২৫ ডিসেম্বর ২০২৬')
        ->assertSeeText('পরিবারে যোগ দিলে:')
        ->assertSeeText('৯০ দিন পর নম্বরটিও মুছে যায়')
        ->assertSee('<strong>মোবাইল নম্বর:</strong>', false)
        ->assertSee('href="'.route('contact').'"', false);
});

it('opens in English when chosen', function () {
    withSession(['locale' => 'en'])->get(route('privacy'))->assertOk()
        ->assertSee('<html lang="en"', false)
        ->assertSeeText('25 December 2026')
        ->assertSeeText('Who sees what');
});

it('says what a family tree keeps, who sees the living, and how to take a name out', function (string $locale, array $lines) {
    $page = withSession(['locale' => $locale])->get(route('privacy'))->assertOk();

    foreach ($lines as $line) {
        $page->assertSeeText($line);
    }
})->with([
    'Bangla' => ['bn', ['পরিবারের গাছে:', 'জীবিত মানুষের নাম দেখে শুধু সেই পাতার পরিবার', 'আপনি নিজে তা সরাতে পারেন']],
    'English' => ['en', ['In a family tree:', 'a living person is seen only by the family of the page they were added from', 'you can take it out yourself']],
]);
