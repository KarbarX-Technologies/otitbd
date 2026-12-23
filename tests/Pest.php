<?php

use App\Models\Memorial;
use App\Models\MemorialMember;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(LazilyRefreshDatabase::class)
    ->in('Feature');

/**
 * A family-only page with an owner.
 *
 * @param  array<string, mixed>  $attributes
 */
function familyPage(array $attributes = []): Memorial
{
    return Memorial::factory()->familyOnly()->create($attributes + ['owner_id' => User::factory()->create()->id]);
}

/**
 * Someone who has joined the page's family.
 *
 * @param  array<string, mixed>  $attributes
 */
function memberOf(Memorial $memorial, array $attributes = []): User
{
    $user = User::factory()->create();
    MemorialMember::factory()->for($memorial)->for($user)->create($attributes);

    return $user;
}
