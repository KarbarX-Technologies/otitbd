<?php

use App\Actions\ApproveDeathReport;
use App\Actions\JoinFamily;
use App\Enums\DeathReportStatus;
use App\Enums\LinkType;
use App\Enums\MemberStatus;
use App\Livewire\FamilyManager;
use App\Models\Memorial;
use App\Models\MemorialInvite;
use App\Models\Person;
use App\Models\User;
use App\Support\FamilyTree;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;

beforeEach(fn () => config()->set('features.family_tree', true));

/**
 * The tree on someone's own page while alive: a grandfather who has passed away and a living uncle.
 *
 * @return array{page: Memorial, owner: User, root: Person, grandfather: Person, uncle: Person}
 */
function ownTree(): array
{
    $owner = User::factory()->create();
    $page = Memorial::factory()->living()->familyOnly()->create(['owner_id' => $owner->id, 'subject_user_id' => $owner->id, 'name_bn' => 'শামীম নিজে']);
    $root = Person::ofPage($page);
    $grandfather = relativeOn($page, ['name_bn' => 'দাদা করিম', 'gender' => 'male']);
    $father = relativeOn($page, ['name_bn' => 'বাবা রহিম', 'gender' => 'male', 'is_living' => true]);
    $uncle = relativeOn($page, ['name_bn' => 'চাচা সালাম', 'gender' => 'male', 'is_living' => true, 'birth_year' => 1960, 'phone' => '+8801712345678']);
    linkUp(LinkType::ParentOf, $grandfather, $father);
    linkUp(LinkType::ParentOf, $grandfather, $uncle);
    linkUp(LinkType::ParentOf, $father, $root);

    return compact('page', 'owner', 'root', 'grandfather', 'uncle');
}

it('brings a cousin from the invitation to the tree, and nowhere else', function () {
    ['page' => $page, 'owner' => $owner] = ownTree();
    actingAs($owner);
    get(route('memorials.members', $page))->assertOk()->assertSee(__('family.tree_note'));
    $url = Livewire::test(FamilyManager::class, ['memorial' => $page])->call('invite')->assertSee(__('family.tree_invite_facts')[2])->get('inviteUrl');

    $cousin = User::factory()->create();
    actingAs($cousin);
    // The name and nothing more: not the years, nor anyone in the tree.
    get($url)->assertOk()->assertSee(__('family.tree_join_page', ['name' => 'শামীম নিজে']))
        ->assertDontSee('দাদা করিম')->assertDontSee('চাচা সালাম')->assertDontSee(__('family.join_page', ['name' => 'শামীম নিজে']));
    post($url, ['name' => 'তারেক', 'relation' => 'ভাই'])->assertRedirect();
    $member = $page->members()->sole();
    get(route('family.waiting', $member))->assertOk();
    get(route('memorials.family', $page))->assertNotFound();

    actingAs($owner);
    Livewire::test(FamilyManager::class, ['memorial' => $page])->call('confirm', $member->id);
    actingAs($cousin);
    get(route('family.waiting', $member))->assertRedirect(route('memorials.family', $page));
    get(route('my.family'))->assertRedirect(route('memorials.family', $page));
    get(route('my.memorials'))->assertOk()->assertSee(route('memorials.family', $page))->assertDontSee('"'.route('memorials.show', $page).'"', false);
});

it('shows a member everyone in the tree, and no way to the page', function (string $route) {
    ['page' => $page] = ownTree();

    actingAs(memberOf($page));
    $seen = get(route($route, $page))->assertOk()->assertSee('চাচা সালাম')->assertSee('দাদা করিম')->assertSee('শামীম নিজে');
    expect($seen->getContent())->not->toContain('"'.route('memorials.show', $page).'"');
})->with(['memorials.family.tree', 'memorials.family.both']);

it('gives a member of the tree the same rights in it as on a memorial page', function () {
    ['page' => $page, 'grandfather' => $grandfather, 'uncle' => $uncle, 'root' => $root] = ownTree();
    $member = memberOf($page);
    actingAs($member);

    post(route('memorials.family.store', $page), ['to' => $uncle->slug, 'relation' => 'son', 'name_bn' => 'নতুন ভাই', 'living' => 'yes'])
        ->assertSessionHasNoErrors()->assertRedirect();
    expect(Person::query()->where('name_bn', 'নতুন ভাই')->sole()->home_memorial_id)->toBe($page->id)
        ->and(FamilyTree::open($page, $member)->phoneOf($uncle))->toBe('+8801712345678');

    foreach ([$root, $grandfather, $uncle] as $person) {
        $entry = get(route('people.show', $person))->assertOk();
        expect($entry->getContent())->not->toContain('"'.route('memorials.show', $page).'"');
    }
    foreach (['memorials.family', 'memorials.family.both', 'memorials.family.add', 'memorials.family.children', 'memorials.members'] as $route) {
        expect(get(route($route, $page))->assertOk()->getContent())->not->toContain('"'.route('memorials.show', $page).'"');
    }
    // Someone else's entry, and the owner's own, are not theirs to change.
    get(route('people.edit', $grandfather))->assertNotFound();
    get(route('people.edit', $root))->assertNotFound();

    Livewire::test(FamilyManager::class, ['memorial' => $page])->call('invite')->assertHasNoErrors()->assertSet('inviteUrl', fn (?string $url): bool => $url !== null);
    post(route('people.invite', $uncle))->assertSessionHas('invite_url');
});

it('keeps everything of the page itself closed to a member of its tree', function () {
    ['page' => $page] = ownTree();
    actingAs($member = memberOf($page));

    foreach (['memorials.show', 'memorials.edit', 'memorials.add', 'memorials.approve', 'memorials.hand-over', 'memorials.ask', 'memorials.join'] as $route) {
        get(route($route, $page))->assertNotFound();
    }
    foreach (['view', 'update', 'manageMedia', 'contribute', 'tellStory', 'approve', 'moderate', 'manageHeirs', 'transfer', 'requestPage', 'manageMembers', 'reportDeath'] as $right) {
        expect($member->can($right, $page))->toBeFalse($right);
    }
    $tree = FamilyTree::open($page, $member);
    expect($tree->opensPage())->toBeFalse()
        ->and($tree->root === null ? 'none' : $tree->pageOf($tree->root))->toBeNull()
        ->and($tree->shareUrl())->toBeNull();
});

it('shows the tree to nobody else', function (?MemberStatus $status) {
    ['page' => $page, 'uncle' => $uncle] = ownTree();
    actingAs($status === null ? User::factory()->create() : memberOf($page, ['status' => $status]));

    foreach (['memorials.family', 'memorials.family.tree', 'memorials.family.both', 'memorials.family.add', 'memorials.members'] as $route) {
        get(route($route, $page))->assertNotFound();
    }
    get(route('people.show', $uncle))->assertNotFound();
    get(route('memorials.join', $page))->assertNotFound();
})->with([null, MemberStatus::Pending, MemberStatus::Declined]);

it('takes nobody without an invitation, nor one whose sender has left', function () {
    ['page' => $page] = ownTree();
    $user = User::factory()->create();
    expect(app(JoinFamily::class)->handle($page, $user, 'কেউ', 'ভাই'))->toBe(JoinFamily::CLOSED);

    $sender = memberOf($page);
    $token = MemorialInvite::issue($page, $sender);
    $page->members()->delete();
    actingAs($user)->get(route('family.join', $token))->assertNotFound();
});

it('closes the tree to someone the owner removes', function () {
    ['page' => $page, 'owner' => $owner] = ownTree();
    $member = memberOf($page);
    actingAs($owner);
    Livewire::test(FamilyManager::class, ['memorial' => $page])->call('remove', $page->members()->sole()->id);

    actingAs($member)->get(route('memorials.family', $page))->assertNotFound();
});

it('opens the page to the tree\'s family once a death report is approved', function () {
    ['page' => $page] = ownTree();
    $member = memberOf($page);
    $heir = User::factory()->create();
    $report = $page->deathReports()->create(['reporter_id' => $heir->id, 'status' => DeathReportStatus::Pending, 'death_date' => '2026-12-01', 'death_precision' => 'day']);

    actingAs($member)->get(route('memorials.show', $page))->assertNotFound();
    expect(app(ApproveDeathReport::class)->handle($report, User::factory()->create(['is_admin' => true])))->toBeTrue();
    actingAs($member)->get(route('memorials.show', $page->refresh()))->assertOk();
});

it('takes no one while the tree is switched off', function () {
    ['page' => $page, 'owner' => $owner] = ownTree();
    $member = memberOf($page);
    config()->set('features.family_tree', false);

    expect($page->takesTreeMembers())->toBeFalse();
    actingAs($owner)->get(route('memorials.members', $page))->assertNotFound();
    actingAs($member)->get(route('my.memorials'))->assertOk()->assertDontSee('শামীম নিজে');
});
