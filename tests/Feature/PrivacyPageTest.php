<?php

use function Pest\Laravel\get;
use function Pest\Laravel\withSession;

it('opens for everyone in Bangla, dated in Bengali numerals, with a contact link', function () {
    get(route('privacy'))->assertOk()
        ->assertSee('<html lang="bn"', false)
        ->assertSeeText('গোপনীয়তা')
        ->assertSeeText('২৪ ডিসেম্বর ২০২৬')
        ->assertSeeText('পরিবারে যোগ দিলে:')
        ->assertSeeText('৯০ দিন পর নম্বরটিও মুছে যায়')
        ->assertSee('<strong>মোবাইল নম্বর:</strong>', false)
        ->assertSee('href="'.route('contact').'"', false);
});

it('opens in English when chosen', function () {
    withSession(['locale' => 'en'])->get(route('privacy'))->assertOk()
        ->assertSee('<html lang="en"', false)
        ->assertSeeText('24 December 2026')
        ->assertSeeText('Who sees what');
});
