<?php

use App\Actions\JoinFamily;
use App\Enums\LinkType;
use App\Enums\MemberStatus;
use App\Livewire\FamilyManager;
use App\Models\Memorial;
use App\Models\MemorialInvite;
use App\Models\MemorialMember;
use App\Models\Person;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;

beforeEach(fn () => config()->set('features.family_tree', true));

/**
 * A page whose living son was invited as himself, with a number in the tree.
 *
 * @param  array<string, mixed>  $attributes
 * @return array{Memorial, Person, string}
 */
function invitedSon(array $attributes = []): array
{
    $page = familyPage(['name_bn' => 'আব্দুল মালেক']);
    $son = relativeOn($page, $attributes + ['name_bn' => 'কামাল', 'is_living' => true, 'birth_year' => 1980, 'phone' => '+8801712345678']);
    linkUp(LinkType::ParentOf, Person::ofPage($page), $son);

    return [$page, $son, route('family.join', MemorialInvite::issue($page, $page->owner, $son))];
}

it('names the invited person only to someone signed in', function () {
    [, , $url] = invitedSon();

    get($url)->assertOk()->assertDontSee('কামাল')->assertDontSee('০১৭১২৩৪৫৬৭৮');
    actingAs(User::factory()->create(['name' => null]))->get($url)->assertOk()
        ->assertSee(__('family.join_is_it_you', ['name' => 'কামাল']))->assertSee('আব্দুল মালেকের ছেলে')
        ->assertDontSee('name="name"', false)->assertDontSee('name="relation"', false)->assertDontSee('০১৭১২৩৪৫৬৭৮');
});

it('takes the name and relation from the tree, not from the form', function () {
    [$page, $son, $url] = invitedSon();
    $user = User::factory()->create(['name' => null, 'phone' => '+8801812345678']);

    actingAs($user)->post($url, ['me' => '1', 'name' => 'ভুয়া নাম', 'relation' => 'রাজা'])->assertSessionHasNoErrors();

    $member = $page->members()->sole();
    expect($member->only('name', 'relation', 'status'))->toBe(['name' => 'কামাল', 'relation' => 'ছেলে', 'status' => MemberStatus::Active])
        ->and($user->refresh()->name)->toBe('কামাল')
        ->and($son->refresh()->user_id)->toBe($user->id);
});

it('lets in at once whoever was invited as an entry and says it is them, once', function (array $account, array $entry) {
    [$page, $son, $url] = invitedSon($entry);
    $user = User::factory()->create($account);

    actingAs($user)->post($url, ['me' => '1'])->assertRedirect(route('memorials.show', $page));

    expect($page->members()->sole()->status)->toBe(MemberStatus::Active)
        ->and($son->refresh()->user_id)->toBe($user->id);
    get(route('memorials.show', $page))->assertOk();
    actingAs(User::factory()->create())->get($url)->assertNotFound();
    post($url, ['me' => '1'])->assertNotFound();
})->with([
    'the phone in the tree' => [['phone' => '+8801712345678'], []],
    'another phone' => [['phone' => '+8801812345678'], []],
    'no phone or birth year in the tree' => [[], ['phone' => null, 'birth_year' => null]],
]);

it('makes someone wait who says it is not them', function () {
    [$page, $son, $url] = invitedSon();

    actingAs(User::factory()->create())->post($url, ['name' => 'জামাল', 'relation' => 'ভাই'])->assertSessionHasNoErrors();

    expect($page->members()->sole()->status)->toBe(MemberStatus::Pending)
        ->and($son->refresh()->user_id)->toBeNull();
    get(route('memorials.show', $page))->assertNotFound();
});

it('makes the second one wait when two links for one entry are opened together', function () {
    [$page, $son] = invitedSon();
    $links = [MemorialInvite::issue($page, $page->owner, $son), MemorialInvite::issue($page, $page->owner, $son)];
    // Both requests read the entry while it was still free.
    $invites = array_map(fn (string $token): ?MemorialInvite => MemorialInvite::usable($token), $links);
    $entries = array_map(fn (?MemorialInvite $invite): ?Person => $invite?->invitedAs(), $invites);
    $join = fn (int $i): string => app(JoinFamily::class)->handle($page, User::factory()->create(), 'কামাল', 'ছেলে', $invites[$i], $entries[$i]);

    expect($join(0))->toBe(JoinFamily::JOINED)->and($join(1))->toBe(JoinFamily::WAITING);
});

it('makes someone wait who came by the general link, whatever they send', function () {
    $page = familyPage();
    actingAs(User::factory()->create())->post(route('family.join.store', MemorialInvite::issue($page, $page->owner)), ['me' => '1', 'relation' => 'ভাই'])
        ->assertSessionHasNoErrors();

    expect($page->members()->sole()->status)->toBe(MemberStatus::Pending);
});

it('opens only the tree of a living person\'s own page, never the page', function () {
    $owner = User::factory()->create();
    $page = Memorial::factory()->familyOnly()->create(['owner_id' => $owner->id, 'subject_user_id' => $owner->id, 'is_living' => true]);
    $brother = relativeOn($page, ['is_living' => true]);
    actingAs(User::factory()->create())->post(route('family.join.store', MemorialInvite::issue($page, $owner, $brother)), ['me' => '1', 'relation' => 'ভাই'])
        ->assertRedirect(route('memorials.family', $page));

    get(route('memorials.family', $page))->assertOk();
    get(route('memorials.show', $page))->assertNotFound();
});

it('makes someone who was removed wait for the owner, even when invited as an entry', function () {
    [$page, , $url] = invitedSon();
    $user = memberOf($page, ['status' => MemberStatus::Declined, 'decided_by' => $page->owner_id, 'decided_at' => now()]);

    actingAs($user)->post($url, ['me' => '1']);

    expect($page->members()->sole()->status)->toBe(MemberStatus::Pending);
});

it('does not give the entry to someone who said it is not them', function () {
    [$page, $son, $url] = invitedSon();
    // Removed before, so their yes to an earlier link for the same entry still waits.
    $jamal = memberOf($page, ['status' => MemberStatus::Declined, 'decided_by' => $page->owner_id, 'decided_at' => now()]);
    actingAs($jamal)->post(route('family.join.store', MemorialInvite::issue($page, $page->owner, $son)), ['me' => '1']);

    get($url.'?other=1')->assertOk()->assertDontSee('কামাল?')->assertSee('name="relation"', false);
    post($url, ['name' => 'জামাল', 'relation' => 'ভাই'])->assertSessionHasNoErrors();
    actingAs($page->owner);
    Livewire::test(FamilyManager::class, ['memorial' => $page])->call('confirm', $page->members()->sole()->id);

    expect($page->members()->sole()->only('name', 'status'))->toBe(['name' => 'জামাল', 'status' => MemberStatus::Active])
        ->and($son->refresh()->user_id)->toBeNull();
});

it('asks only for the relation when the tree does not say it', function () {
    $page = familyPage();
    Person::ofPage($page);
    $url = route('family.join', MemorialInvite::issue($page, $page->owner, relativeOn($page, ['name_bn' => 'কামাল', 'is_living' => true])));
    actingAs(User::factory()->create());

    get($url)->assertSee('কামাল')->assertDontSee('name="name"', false)->assertSee('name="relation"', false);
    post($url, ['me' => '1'])->assertSessionHasErrors('relation');
    post($url, ['me' => '1', 'relation' => 'ভাই'])->assertSessionHasNoErrors();

    expect(MemorialMember::sole()->only('name', 'relation'))->toBe(['name' => 'কামাল', 'relation' => 'ভাই']);
});

it('does not ask an account that has a name for it again', function () {
    $page = familyPage();
    $url = route('family.join', MemorialInvite::issue($page, $page->owner));
    actingAs(User::factory()->create(['name' => 'রিনা']));

    get($url)->assertSee('রিনা')->assertDontSee('name="name"', false);
    post($url, ['relation' => 'বোন'])->assertSessionHasNoErrors();

    expect(MemorialMember::sole()->name)->toBe('রিনা');
});

it('opens an account from the link with a phone and one password, and comes back to the invitation', function () {
    [$page, , $url] = invitedSon();
    $code = null;
    Log::shouldReceive('info')->once()->withArgs(function (string $message) use (&$code): bool {
        preg_match('/OtitBD code: (\d{6})/', $message, $match);
        $code = $match[1] ?? null;

        return true;
    });

    get($url)->assertSee('name="one_password"', false)->assertDontSee('password_confirmation');
    post(route('register.store'), ['one_password' => '1', 'login' => '01712345678', 'password' => 'a-long-secret'])->assertRedirect(route('login.code'));
    post(route('login.verify'), ['code' => (string) $code])->assertRedirect($url);
    post($url, ['me' => '1'])->assertRedirect(route('memorials.show', $page));

    expect(Hash::check('a-long-secret', (string) User::query()->where('phone', '+8801712345678')->sole()->password))->toBeTrue();
});

it('still asks for the password twice on the ordinary form', function () {
    post(route('register.store'), ['login' => '01712345678', 'password' => 'a-long-secret'])->assertSessionHasErrors('password');
});
