<?php

use App\Enums\LinkType;
use App\Livewire\MemorialEditor;
use App\Models\Memorial;
use App\Models\Person;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

beforeEach(fn () => config()->set('features.family_tree', true));

it('is only for someone signed in, and does not exist while the switch is off', function () {
    get(route('my.family'))->assertRedirect(route('login'));

    config()->set('features.family_tree', false);
    $page = familyPage();
    actingAs($page->owner ?? throw new RuntimeException);
    get(route('my.family'))->assertNotFound();
    get(route('my.memorials'))->assertOk()->assertDontSee(route('my.family'))->assertDontSee(route('memorials.family', $page));
});

it('opens the tree straight away for someone with one page, owned or joined', function () {
    $page = familyPage();
    linkUp(LinkType::ParentOf, Person::ofPage($page), relativeOn($page));
    $owner = $page->owner ?? throw new RuntimeException;
    $member = memberOf($page);

    foreach ([$owner, $member] as $user) {
        // Not yet asked which words the family uses: that question is on the page of the close family.
        actingAs($user)->get(route('my.family'))->assertRedirect(route('memorials.family', $page));
        $user->forceFill(['kin_words' => 'dada'])->save();
        actingAs($user)->get(route('my.family'))->assertRedirect(route('memorials.family.tree', $page));
    }
});

it('starts a tree with nobody else in it on the page of the close family', function () {
    $page = familyPage();
    $owner = $page->owner ?? throw new RuntimeException;
    $owner->forceFill(['kin_words' => 'dada'])->save();

    actingAs($owner)->get(route('my.family'))->assertRedirect(route('memorials.family', $page));
    get(route('memorials.family.tree', $page))->assertRedirect(route('memorials.family', $page));
});

it('lets someone with several pages choose, and names no page they are not in', function () {
    $page = familyPage(['name_bn' => 'আমার নানা']);
    $user = $page->owner ?? throw new RuntimeException;
    $joined = familyPage(['name_bn' => 'আমার দাদা']);
    memberOf($joined, ['user_id' => $user->id]);
    $waiting = familyPage(['name_bn' => 'অপেক্ষার পাতা']);
    memberOf($waiting, ['user_id' => $user->id, 'status' => 'pending']);
    familyPage(['name_bn' => 'অন্যের পাতা']);
    Memorial::factory()->notable()->create(['owner_id' => $user->id, 'name_bn' => 'বরেণ্য মানুষ']);

    actingAs($user)->get(route('my.family'))->assertOk()
        ->assertSee('আমার নানা')->assertSee(route('memorials.family', $page))
        ->assertSee('আমার দাদা')->assertSee(route('memorials.family', $joined))
        ->assertDontSee('অপেক্ষার পাতা')->assertDontSee('অন্যের পাতা')->assertDontSee('বরেণ্য মানুষ');
});

it('asks someone with no page whom to start with', function () {
    actingAs(User::factory()->create())->get(route('my.family'))->assertOk()
        ->assertSee(__('tree.start_question'))
        ->assertSee(route('memorials.create-own', ['for' => 'tree']))
        ->assertSee(route('memorials.create', ['for' => 'tree']));
});

it('goes to the tree after making the page it starts from', function (bool $own) {
    actingAs(User::factory()->create());
    get(route($own ? 'memorials.create-own' : 'memorials.create', ['for' => 'tree']))->assertOk();

    Livewire::test(MemorialEditor::class, ['own' => $own, 'forTree' => true])->set('nameBn', 'তানিয়া')->call('save')->assertHasNoErrors()
        ->assertRedirect(route('memorials.family', $page = Memorial::query()->sole()));
    get(route('memorials.family', $page))->assertOk()->assertSee(__('tree.first_note'));
    // Nobody living is told they have a memorial page.
    $own ? get(route('memorials.family', $page))->assertDontSee('স্মৃতির পাতা')->assertSee(__('editor.own_badge')) : get(route('memorials.family', $page))->assertSee('স্মৃতির পাতা');
})->with(['own page' => true, 'someone who has passed away' => false]);

it('goes to the page itself when it was not made for a tree', function () {
    Auth::login(User::factory()->create());

    Livewire::test(MemorialEditor::class)->set('nameBn', 'তানিয়া')->call('save')
        ->assertRedirect(route('memorials.show', Memorial::query()->sole()));
});

it('shows the tree in the menu and beside each page on the dashboard', function () {
    $page = familyPage();
    $user = $page->owner ?? throw new RuntimeException;
    $joined = familyPage();
    memberOf($joined, ['user_id' => $user->id]);

    actingAs($user)->get(route('home'))->assertSee(route('my.family'));
    actingAs($user)->get(route('my.memorials'))->assertOk()
        ->assertSee(route('my.family'))->assertSee(route('memorials.family.tree', $page))->assertSee(route('memorials.family.tree', $joined));
});
