<?php

use App\Actions\RemovePerson;
use App\Enums\LinkType;
use App\Enums\MemberStatus;
use App\Models\Memorial;
use App\Models\Person;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\put;

/** An invented number, in every form it could leak. */
const NUMBER = '+8801700000000';
const TRACES = ['1700000000', '১৭০০০০০০০০', 'tel:', 'wa.me/880'];

beforeEach(fn () => config()->set('features.family_tree', true));

/**
 * The page's person has a living child with a number.
 *
 * @param  array<string, mixed>  $attributes
 */
function withPhone(Memorial $page, array $attributes = []): Person
{
    $child = relativeOn($page, $attributes + ['is_living' => true, 'birth_year' => 1980, 'name_bn' => 'নমুনা সন্তান', 'phone' => NUMBER]);
    linkUp(LinkType::ParentOf, Person::ofPage($page), $child);

    return $child;
}

/** @return list<string> every address of the tree that could carry the number */
function treeAddresses(Memorial $page, Person $person): array
{
    return [
        route('memorials.family.tree', $page),
        route('memorials.family.tree', [$page, 'person' => $person->slug]),
        route('memorials.family.tree', [$page, 'person' => $person->slug, 'view' => 'branch']),
        route('memorials.family.tree', [$page, 'q' => 'নমুনা']),
        route('memorials.family', $page),
        route('memorials.family', [$page, 'person' => $person->slug]),
        route('memorials.show', $page),
        route('people.show', $person),
        route('people.edit', $person),
        route('people.phone', $person),
    ];
}

/** @param  TestResponse<Response>  $response */
function expectNoNumber(TestResponse $response): void
{
    $raw = $response->baseResponse->headers.$response->getContent();
    foreach (TRACES as $trace) {
        expect(str_contains($raw, $trace))->toBeFalse("found $trace");
    }
}

it('shows the number to the owner and to every member who has joined', function () {
    $page = familyPage();
    $child = withPhone($page);

    foreach ([$page->owner, memberOf($page)] as $viewer) {
        actingAs($viewer)->get(route('memorials.family.tree', [$page, 'person' => $child->slug]))->assertOk()
            ->assertSee('href="tel:+8801700000000"', false)
            ->assertSee('href="https://wa.me/8801700000000"', false)
            ->assertSee('aria-label="নমুনা সন্তানকে ফোন করুন"', false)
            ->assertSeeText('০১৭০০০০০০০০ · নম্বর শুধু পরিবার দেখে')
            ->assertHeader('Cache-Control', 'no-store, private');
    }
});

it('gives no number to anyone else, in any form', function (Closure $viewer, bool $isPublic) {
    $page = $isPublic ? Memorial::factory()->create(['owner_id' => User::factory()->create()->id]) : familyPage();
    $child = withPhone($page);
    $user = $viewer($page);
    if ($user !== null) {
        actingAs($user);
    }

    foreach (treeAddresses($page, $child) as $address) {
        expectNoNumber(get($address));
    }
})->with([
    'a guest' => [fn () => null],
    'a stranger with an account' => [fn () => User::factory()->create()],
    'someone still asking to join' => [fn (Memorial $page) => memberOf($page, ['status' => MemberStatus::Pending])],
    'a member of another family' => [fn () => memberOf(familyPage())],
    'an admin' => [fn () => User::factory()->create(['is_admin' => true])],
])->with(['public page' => true, 'family page' => false]);

it('gives no number to the family of a page joined to this one', function () {
    [$page, $other] = [familyPage(), familyPage()];
    $child = withPhone($page);
    // Their own page belongs to the other family, who therefore sees the person, but not the number.
    $child->update(['memorial_id' => $other->id]);
    $other->update(['is_living' => true, 'birth_date' => '1980-01-01', 'death_date' => null]);
    $viewer = memberOf($other);

    actingAs($viewer)->get(route('memorials.family.tree', [$other, 'person' => $child->slug]))->assertOk();
    foreach (treeAddresses($other, $child) as $address) {
        expectNoNumber(actingAs($viewer)->get($address));
    }
    actingAs(memberOf($page))->get(route('memorials.family.tree', [$page, 'person' => $child->slug]))->assertOk()->assertSee('tel:+8801700000000', false);
});

it('shows no number of someone who may be under 18, even to the owner', function (?int $years) {
    $page = familyPage();
    $child = withPhone($page, ['birth_year' => $years === null ? null : now('Asia/Dhaka')->year - $years]);

    foreach (treeAddresses($page, $child) as $address) {
        expectNoNumber(actingAs($page->owner)->get($address)->assertOk());
    }
})->with(['12' => 12, 'maybe 17' => 18, 'not known' => null]);

it('deletes the number when someone is marked as passed away', function () {
    $page = familyPage();
    $child = withPhone($page);

    actingAs($page->owner)->put(route('people.update', $child), ['name_bn' => 'নমুনা সন্তান', 'living' => 'no'])->assertRedirect();

    expect(DB::table('people')->where('id', $child->id)->value('phone'))->toBeNull();
    foreach (treeAddresses($page, $child) as $address) {
        expectNoNumber(actingAs($page->owner)->get($address));
    }
});

it('deletes the number when their own page says they have passed away', function () {
    $page = familyPage();
    $own = familyPage(['is_living' => true, 'birth_date' => '1980-01-01', 'death_date' => null]);
    $child = withPhone($page, ['memorial_id' => $own->id]);

    $own->update(['is_living' => false]);

    expect(DB::table('people')->where('id', $child->id)->value('phone'))->toBeNull();
});

it('does not take the number along to another family', function (Closure $leave) {
    $page = familyPage();
    $own = familyPage(['is_living' => true, 'birth_date' => '1980-01-01', 'death_date' => null]);
    $child = withPhone($page, ['memorial_id' => $own->id]);

    $leave($page, $child);

    expect($child->refresh()->home_memorial_id)->toBe($own->id)->and($child->phone)->toBeNull();
})->with([
    'taken out of the tree' => [fn (Memorial $page, Person $child) => app(RemovePerson::class)->handle($child)],
    'the page is deleted' => [fn (Memorial $page) => $page->delete()],
]);

it('keeps the number encrypted, and out of arrays and JSON', function () {
    $child = withPhone(familyPage());

    expect(DB::table('people')->where('id', $child->id)->value('phone'))->not->toContain('1700000000')
        ->and($child->refresh()->phone)->toBe(NUMBER)
        ->and($child->toArray())->not->toHaveKey('phone')
        ->and(str_contains($child->toJson(), '1700000000'))->toBeFalse();
});

it('lets the owner, whoever added them and the person themselves write the number', function (Closure $who) {
    $page = familyPage();
    $child = withPhone($page, ['phone' => null]);
    $user = $who($page, $child);

    actingAs($user)->get(route('memorials.family.tree', [$page, 'person' => $child->slug]))->assertSeeText('ফোন নম্বর যোগ করুন');
    actingAs($user)->get(route('people.phone', $child))->assertOk()
        ->assertSeeText('এই পাতার পুরো পরিবার নম্বরটি দেখবে')->assertHeader('Cache-Control', 'no-store, private');
    actingAs($user)->put(route('people.phone.save', $child), ['phone' => '০১৭০০-০০০০০০'])
        ->assertRedirect(route('memorials.family.tree', [$page, 'person' => $child->slug]));
    expect($child->refresh()->phone)->toBe(NUMBER);

    actingAs($user)->get(route('people.phone', $child))->assertSee('০১৭০০০০০০০০');
    actingAs($user)->delete(route('people.phone.remove', $child))->assertRedirect();
    expect($child->refresh()->phone)->toBeNull();
})->with([
    'the owner' => [fn (Memorial $page) => $page->owner],
    'whoever added them' => [function (Memorial $page, Person $child) {
        $child->update(['added_by' => ($user = memberOf($page))->id]);

        return $user;
    }],
    'the person' => [function (Memorial $page, Person $child) {
        $child->update(['user_id' => ($user = memberOf($page))->id]);

        return $user;
    }],
]);

it('lets nobody else write or remove it', function (Closure $who) {
    $page = familyPage();
    $child = withPhone($page);
    $user = $who($page);

    actingAs($user)->get(route('people.phone', $child))->assertNotFound();
    actingAs($user)->put(route('people.phone.save', $child), ['phone' => '01800000000'])->assertNotFound();
    actingAs($user)->delete(route('people.phone.remove', $child))->assertNotFound();
    expect($child->refresh()->phone)->toBe(NUMBER);
})->with([
    'another member' => [fn (Memorial $page) => memberOf($page)],
    'someone still asking to join' => [fn (Memorial $page) => memberOf($page, ['status' => MemberStatus::Pending])],
    'a stranger' => [fn () => User::factory()->create()],
]);

it('shows another member the number, but no way to add or change one', function () {
    $page = familyPage();
    $child = withPhone($page);
    $member = memberOf($page);
    $address = route('memorials.family.tree', [$page, 'person' => $child->slug]);

    actingAs($member)->get($address)->assertDontSee(route('people.phone', $child), false);
    $child->update(['phone' => null]);
    actingAs($member)->get($address)->assertDontSeeText('ফোন নম্বর যোগ করুন');
});

it('sends a guest to sign in, and takes no number for someone who has passed away', function () {
    $page = familyPage();
    $child = withPhone($page);
    get(route('people.phone', $child))->assertRedirect(route('login'));

    $child->update(['is_living' => false]);
    actingAs($page->owner)->put(route('people.phone.save', $child), ['phone' => '01700000000'])->assertNotFound();
    expect($child->refresh()->phone)->toBeNull();
});

it('asks for the birth year first, and takes no number of a child', function () {
    $page = familyPage();
    $child = withPhone($page, ['birth_year' => null, 'phone' => null]);
    $year = now('Asia/Dhaka')->year;
    actingAs($page->owner);

    get(route('people.phone', $child))->assertSee('name="birth_year"', false);
    put(route('people.phone.save', $child), ['phone' => '01700000000'])->assertSessionHasErrors('birth_year');
    put(route('people.phone.save', $child), ['phone' => '01700000000', 'birth_year' => (string) ($year - 10)])->assertSessionHasErrors('birth_year');
    expect($child->refresh()->only('phone', 'birth_year'))->toBe(['phone' => null, 'birth_year' => null]);

    put(route('people.phone.save', $child), ['phone' => '01700000000', 'birth_year' => '১৯৮০', 'birth_about' => '1'])->assertSessionHasNoErrors();
    expect($child->refresh()->only('phone', 'birth_year', 'birth_about'))->toBe(['phone' => NUMBER, 'birth_year' => 1980, 'birth_about' => true]);

    $child->update(['birth_year' => $year - 10]);
    get(route('people.phone', $child))->assertDontSee('name="phone"', false)->assertSeeText('নম্বর মুছে ফেলুন');
    get(route('memorials.family.tree', [$page, 'person' => $child->slug]))->assertDontSeeText('ফোন নম্বর যোগ করুন');
});

it('refuses what is not a Bangladesh mobile number', function (mixed $typed) {
    $page = familyPage();
    $child = withPhone($page, ['phone' => null]);

    actingAs($page->owner)->put(route('people.phone.save', $child), ['phone' => $typed])->assertSessionHasErrors('phone');
    expect($child->refresh()->phone)->toBeNull();
})->with(['nothing' => '', 'too short' => '0170000', 'words' => 'javascript:alert(1)', 'a list' => [['01700000000']]]);
