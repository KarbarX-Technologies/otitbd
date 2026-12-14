<?php

use App\Models\Memorial;
use App\Models\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

it('sends someone who is not signed in to sign in first', function () {
    get(route('my.memorials'))->assertRedirect(route('login'));
});

it('lists only the pages the signed-in person owns, with their visibility and edit links', function () {
    $user = User::factory()->create();
    $mine = Memorial::factory()->familyOnly()->create(['owner_id' => $user->id, 'name_bn' => 'আমার মা']);
    $someoneElses = Memorial::factory()->familyOnly()->create(['owner_id' => User::factory()->create()->id, 'name_bn' => 'অন্যের গোপন পাতা']);
    Memorial::factory()->create(['name_bn' => 'কারও না পাতা']);
    actingAs($user);

    get(route('my.memorials'))
        ->assertOk()
        ->assertSee('আমার মা')
        ->assertSee('শুধু পরিবার')
        ->assertSee(route('memorials.show', $mine))
        ->assertSee(route('memorials.edit', $mine))
        ->assertDontSee('অন্যের গোপন পাতা')
        ->assertDontSee(route('memorials.edit', $someoneElses))
        ->assertDontSee('কারও না পাতা');
});

it('invites someone with no pages to make one', function () {
    actingAs(User::factory()->create());

    get(route('my.memorials'))->assertOk()->assertSee(__('editor.mine_empty'))->assertSee(route('memorials.create'));
});

it('puts "my pages" in the header only for someone signed in', function () {
    get(route('home'))->assertDontSee(route('my.memorials'));

    actingAs(User::factory()->create());
    get(route('home'))->assertSee(route('my.memorials'));
});

it('puts the account page and log out in the header menu for someone signed in', function () {
    get(route('home'))->assertDontSee(route('logout'))->assertDontSee(route('account.edit'));

    actingAs(User::factory()->create());
    get(route('home'))->assertSee(route('logout'))->assertSee(route('account.edit'))->assertSee(__('auth.logout'));
});
