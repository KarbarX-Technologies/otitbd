<?php

use App\Enums\LinkType;
use App\Models\FamilyLink;
use App\Models\Memorial;
use App\Models\MemorialMember;
use App\Models\Person;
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

/**
 * Someone added to the family tree from this page: passed away and only a name, unless told otherwise.
 *
 * @param  array<string, mixed>  $attributes
 */
function relativeOn(Memorial $memorial, array $attributes = []): Person
{
    return Person::factory()->create($attributes + ['home_memorial_id' => $memorial->id]);
}

/** Store a link as it is, without the rules of LinkPeople. */
function linkUp(LinkType $type, Person $from, Person $to): FamilyLink
{
    return FamilyLink::query()->create([
        'type' => $type, 'from_person_id' => $from->id, 'to_person_id' => $to->id, 'approved_at' => now(),
    ]);
}
