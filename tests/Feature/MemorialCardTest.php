<?php

use App\Models\Memorial;
use App\Models\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

it('prints a QR card for a public page, pointing at the plain page address', function () {
    $memorial = Memorial::factory()->create();

    get(route('memorials.card', $memorial))
        ->assertOk()
        ->assertSee('রহিমা খাতুন')
        ->assertSee('<svg', false)
        ->assertSee('<meta name="robots" content="noindex">', false)
        ->assertViewHas('pageUrl', route('memorials.show', $memorial))
        ->assertDontSee($memorial->link_token);
});

it('offers the card on a public page', function () {
    $memorial = Memorial::factory()->create();

    get(route('memorials.show', $memorial))->assertSee(route('memorials.card', $memorial));
});

it('prints a link-only page only with its secret key, and the QR keeps the key', function () {
    $memorial = Memorial::factory()->linkOnly()->create();

    get(route('memorials.card', $memorial))->assertNotFound();
    get(route('memorials.card', [$memorial, 'key' => 'wrong']))->assertNotFound();
    get(route('memorials.card', [$memorial, 'key' => $memorial->link_token]))
        ->assertOk()
        ->assertViewHas('pageUrl', route('memorials.show', [$memorial, 'key' => $memorial->link_token]));
});

it('offers the card on a link-only page with the key in its address', function () {
    $memorial = Memorial::factory()->linkOnly()->create();

    get(route('memorials.show', [$memorial, 'key' => $memorial->link_token]))
        ->assertSee(e(route('memorials.card', [$memorial, 'key' => $memorial->link_token])), false);
});

it('has no card for a family-only page, not even for its owner', function () {
    $owner = User::factory()->create();
    $memorial = Memorial::factory()->familyOnly()->create(['owner_id' => $owner->id]);

    get(route('memorials.card', $memorial))->assertNotFound();

    actingAs($owner);
    get(route('memorials.card', $memorial))->assertNotFound();
    get(route('memorials.show', $memorial))->assertOk()->assertDontSee(route('memorials.card', $memorial));
});

it('never prints a living person without consent', function () {
    get(route('memorials.card', Memorial::factory()->living()->create()))->assertNotFound();
});

it('does not print a বরেণ্য page while the section is switched off', function () {
    get(route('memorials.card', Memorial::factory()->notable()->create()))->assertNotFound();
});
