<?php

use App\Actions\DeleteUser;
use App\Enums\LinkType;
use App\Models\FamilyLink;
use App\Models\Memorial;
use App\Models\Person;
use App\Models\User;
use Illuminate\Database\QueryException;

it('keeps the tree off until it is switched on', function () {
    expect(config('features.family_tree'))->toBeFalse();
});

it('makes one entry for the person of a page, with what the page knows', function () {
    $memorial = familyPage(['name_bn' => 'আব্দুল মালেক']);

    $person = Person::ofPage($memorial);

    expect(Person::ofPage($memorial)->is($person))->toBeTrue()
        ->and($person->isRoot())->toBeTrue()
        ->and($person->name_bn)->toBe('আব্দুল মালেক')
        ->and($person->is_living)->toBeFalse()
        ->and($person->birth_year)->toBe(1948)
        ->and($person->death_year)->toBe(2019);
});

it('never guesses whether someone is living', function () {
    Person::query()->create(['home_memorial_id' => familyPage()->id, 'name_bn' => 'কামাল']);
})->throws(QueryException::class);

it('follows the page when an admin corrects living or passed away', function () {
    $memorial = Memorial::factory()->living()->create();
    $person = Person::ofPage($memorial);

    $memorial->update(['is_living' => false, 'death_date' => '2026-01-01', 'death_precision' => 'year']);

    expect($person->refresh()->is_living)->toBeFalse();
});

it('deletes the names with the page, but keeps a relative who has their own page', function () {
    $memorial = familyPage();
    $root = Person::ofPage($memorial);
    $nameOnly = relativeOn($memorial);
    $theirs = familyPage();
    $withPage = relativeOn($memorial, ['memorial_id' => $theirs->id]);
    linkUp(LinkType::ParentOf, $nameOnly, $root);

    $memorial->delete();

    expect(Person::query()->pluck('id')->all())->toBe([$withPage->id])
        ->and($withPage->refresh()->home_memorial_id)->toBe($theirs->id)
        ->and(FamilyLink::query()->count())->toBe(0);
});

it('keeps the people an account added, and its own entry as a name', function () {
    $memorial = familyPage();
    $member = memberOf($memorial);
    $added = relativeOn($memorial, ['added_by' => $member->id]);
    $self = relativeOn($memorial, ['user_id' => $member->id, 'is_living' => true]);

    app(DeleteUser::class)->handle($member);

    expect($added->refresh()->added_by)->toBeNull()
        ->and($self->refresh()->user_id)->toBeNull()
        ->and($self->is_living)->toBeTrue();
});

it('finds the same family trees in a query as one by one', function () {
    $user = User::factory()->create();
    $owned = familyPage(['owner_id' => $user->id]);
    $joined = familyPage();
    $asked = familyPage();
    $own = Memorial::factory()->familyOnly()->living()->create(['owner_id' => User::factory()->create()->id, 'subject_user_id' => User::factory()->create()->id]);
    foreach ([[$joined, 'active'], [$asked, 'pending'], [$own, 'active']] as [$page, $status]) {
        $page->members()->create(['user_id' => $user->id, 'status' => $status]);
    }

    $ids = Memorial::query()->treeFamilyOf($user)->pluck('id')->sort()->values()->all();

    expect($ids)->toBe([$owned->id, $joined->id, $own->id])
        ->and(Memorial::all()->filter(fn (Memorial $page) => $page->isTreeFamily($user))->pluck('id')->sort()->values()->all())->toBe($ids);
});
