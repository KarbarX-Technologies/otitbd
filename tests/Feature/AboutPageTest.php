<?php

use function Pest\Laravel\get;
use function Pest\Laravel\withSession;

it('opens for everyone in Bangla, with the ledger, privacy, create and contact links', function () {
    get(route('about'))->assertOk()
        ->assertSee('<html lang="bn"', false)
        ->assertSeeText('আমাদের কথা')
        ->assertSeeText('KarbarX Technologies')
        ->assertSee('href="'.route('ledger').'"', false)
        ->assertSee('href="'.route('privacy').'"', false)
        ->assertSee('href="'.route('memorials.create').'"', false)
        ->assertSee('href="'.route('contact').'"', false);
});

it('opens in English when chosen', function () {
    withSession(['locale' => 'en'])->get(route('about'))->assertOk()
        ->assertSee('<html lang="en"', false)
        ->assertSeeText('About us')
        ->assertSeeText('The family decides');
});
