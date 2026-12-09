<?php

use function Pest\Laravel\from;
use function Pest\Laravel\get;

it('remembers the chosen language and goes back', function () {
    from(route('home'))
        ->get(route('locale.switch', 'en'))
        ->assertRedirect(route('home'))
        ->assertSessionHas('locale', 'en');
});

it('rejects an unknown language', function () {
    get('/locale/fr')->assertNotFound();
});
