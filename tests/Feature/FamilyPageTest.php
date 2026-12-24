<?php

use App\Enums\Gender;
use App\Enums\LinkType;
use App\Enums\Visibility;
use App\Models\FamilyLink;
use App\Models\Memorial;
use App\Models\Person;
use App\Models\User;
use App\Support\FamilyTree;
use Illuminate\Support\Str;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;

beforeEach(fn () => config()->set('features.family_tree', true));

/** A public page of আব্দুল মালেক with a living son, কামাল, and a son who has passed away, হাসান. */
function malek(): Memorial
{
    $page = Memorial::factory()->create(['owner_id' => User::factory()->create()->id, 'name_bn' => 'আব্দুল মালেক']);
    $root = Person::ofPage($page);
    linkUp(LinkType::ParentOf, $root, relativeOn($page, ['name_bn' => 'কামাল হোসেন', 'is_living' => true]));
    linkUp(LinkType::ParentOf, $root, relativeOn($page, ['name_bn' => 'হাসান মাহমুদ', 'birth_year' => 1968]));

    return $page;
}

function personNamed(string $name): Person
{
    return Person::query()->where('name_bn', $name)->firstOrFail();
}

/** The owner of the page. */
function ownerOf(Memorial $page): User
{
    return $page->owner ?? throw new RuntimeException('The page has no owner.');
}

it('does not exist while the switch is off', function () {
    config()->set('features.family_tree', false);
    $page = malek();

    actingAs(ownerOf($page))->get(route('memorials.family', $page))->assertNotFound();
    actingAs(ownerOf($page))->get(route('memorials.family.add', $page))->assertNotFound();
    actingAs(ownerOf($page))->post(route('memorials.family.store', $page))->assertNotFound();
    actingAs(ownerOf($page))->post(route('kin-words'), ['kin_words' => 'dada'])->assertNotFound();
});

it('never puts a living person in what a stranger is sent', function () {
    $page = malek();

    get(route('memorials.family', $page))->assertOk()
        ->assertSee('হাসান মাহমুদ')->assertSee('১৯৬৮')->assertSee('noindex', false)
        ->assertDontSee('কামাল')->assertDontSee(personNamed('কামাল হোসেন')->slug)
        ->assertDontSee(__('tree.add'));
    get(route('memorials.family', [$page, 'person' => personNamed('কামাল হোসেন')->slug]))->assertNotFound();
});

it('shows the family everyone, and offers to add', function () {
    $page = malek();

    actingAs(memberOf($page))->get(route('memorials.family', $page))->assertOk()
        ->assertSee('কামাল হোসেন')->assertSee(__('tree.add'))->assertSee(__('tree.not_legal'));
});

it('is not found for a page the visitor may not open, and opens with the link\'s key', function () {
    $page = malek();
    $page->update(['visibility' => Visibility::Link]);

    get(route('memorials.family', $page))->assertNotFound();
    get(route('memorials.family', [$page, 'key' => $page->link_token]))->assertOk()
        ->assertSee(e(route('memorials.family', [$page, 'person' => personNamed('হাসান মাহমুদ')->slug, 'key' => $page->link_token])), false);
});

it('is not found for a visitor when there is nobody they may see', function () {
    $page = malek();
    personNamed('হাসান মাহমুদ')->delete();

    get(route('memorials.family', $page))->assertNotFound();
});

it('starts with the person alone and empty places, for the family only', function () {
    $page = familyPage();

    actingAs(ownerOf($page))->get(route('memorials.family', $page))->assertOk()
        ->assertSee(__('tree.first_note'))
        ->assertSee(e(route('memorials.family.add', [$page, 'to' => Person::query()->firstOrFail()->slug, 'as' => 'father'])), false);
    expect(Person::query()->count())->toBe(1);
});

it('puts the person who was tapped in the middle', function () {
    $page = malek();

    get(route('memorials.family', [$page, 'person' => personNamed('হাসান মাহমুদ')->slug]))->assertOk()
        ->assertSee('হাসান মাহমুদের পরিবার')
        ->assertSeeInOrder(['আব্দুল মালেক', 'বাবা বা মা', 'হাসান মাহমুদ']);
});

it('adds a grandfather\'s father from the grandfather', function () {
    $page = malek();
    actingAs(ownerOf($page))->post(route('memorials.family.store', $page), [
        'to' => Person::ofPage($page)->slug, 'relation' => 'father', 'name_bn' => ' রহিম উদ্দিন ', 'living' => 'no', 'birth_year' => '১৮৯৮', 'birth_about' => '1',
    ])->assertRedirect(route('memorials.family', [$page, 'person' => Person::ofPage($page)->slug]));

    $rahim = personNamed('রহিম উদ্দিন');
    expect([$rahim->birth_year, $rahim->birth_about, $rahim->is_living, $rahim->gender])->toBe([1898, true, false, Gender::Male]);

    actingAs(ownerOf($page))->post(route('memorials.family.store', $page), [
        'to' => $rahim->slug, 'relation' => 'father', 'name_bn' => 'করিম উদ্দিন', 'living' => 'no',
    ])->assertSessionHasNoErrors();
    expect(FamilyLink::query()->where('to_person_id', $rahim->id)->value('from_person_id'))->toBe(personNamed('করিম উদ্দিন')->id);
});

it('asks for a name, a relation, and living or not, and keeps what was typed', function () {
    $page = malek();
    $send = fn (array $form) => actingAs(ownerOf($page))->from(route('memorials.family.add', $page))->post(route('memorials.family.store', $page), $form);

    $send(['name_bn' => 'শিরিন', 'living' => 'yes'])->assertSessionHasErrors(['relation' => __('tree.errors.relation')])->assertSessionHasInput('name_bn', 'শিরিন');
    $send(['relation' => 'daughter', 'living' => 'yes'])->assertSessionHasErrors(['name_bn' => __('tree.errors.name')]);
    $send(['relation' => 'daughter', 'name_bn' => 'শিরিন'])->assertSessionHasErrors(['living' => __('tree.errors.living')]);
    $send(['relation' => 'daughter', 'name_bn' => 'শিরিন', 'living' => 'yes', 'birth_year' => '65'])->assertSessionHasErrors(['birth_year' => __('tree.errors.year')]);
    expect(Person::query()->where('name_bn', 'শিরিন')->exists())->toBeFalse();

    // A death year of someone living is not kept.
    $send(['relation' => 'daughter', 'name_bn' => 'শিরিন', 'living' => 'yes', 'death_year' => '2019'])->assertSessionHasNoErrors();
    expect(personNamed('শিরিন')->death_year)->toBeNull();
});

it('lets nobody outside the family add', function () {
    $page = malek();
    $form = ['relation' => 'son', 'name_bn' => 'অচেনা', 'living' => 'no'];

    post(route('memorials.family.store', $page), $form)->assertRedirect(route('login'));
    foreach ([User::factory()->create(), User::factory()->create(['is_admin' => true]), memberOf($page, ['status' => 'pending'])] as $user) {
        actingAs($user)->get(route('memorials.family.add', $page))->assertNotFound();
        actingAs($user)->post(route('memorials.family.store', $page), $form)->assertNotFound();
    }
    expect(Person::query()->where('name_bn', 'অচেনা')->exists())->toBeFalse();
});

it('offers only what is possible', function () {
    $page = familyPage();
    $root = Person::ofPage($page);
    $form = fn () => actingAs(ownerOf($page))->get(route('memorials.family.add', $page))->assertOk();

    $form()->assertSee('id="is-father"', false)->assertDontSee('id="is-brother"', false)->assertSee(__('tree.errors.parent_first'));
    linkUp(LinkType::ParentOf, relativeOn($page), $root);
    $form()->assertDontSee('id="is-father"', false)->assertSee('id="is-mother"', false)->assertSee('id="is-brother"', false)->assertSee('name="married"', false);
});

it('joins another page only when the owner looks after both', function () {
    $page = familyPage();
    $mine = familyPage(['owner_id' => $page->owner_id, 'name_bn' => 'আমার নানা']);
    $theirs = familyPage(['name_bn' => 'অন্যের পাতা']);
    $form = ['to' => Person::ofPage($page)->slug, 'relation' => 'father'];

    actingAs(ownerOf($page))->get(route('memorials.family.add', $page))->assertSee('আমার নানা')->assertDontSee('অন্যের পাতা');
    actingAs(memberOf($page))->get(route('memorials.family.add', $page))->assertDontSee('আমার নানা');
    actingAs(ownerOf($page))->post(route('memorials.family.store', $page), $form + ['page' => $theirs->slug])->assertSessionHasErrors('name_bn');
    actingAs(ownerOf($page))->post(route('memorials.family.store', $page), $form + ['page' => $mine->slug])->assertSessionHasNoErrors();

    expect(FamilyLink::query()->value('from_person_id'))->toBe(Person::ofPage($mine)->id);
});

it('asks once which words a family uses, and uses them', function () {
    $page = malek();
    $father = relativeOn($page, ['name_bn' => 'রহিম']);
    $grandfather = relativeOn($page, ['name_bn' => 'করিম']);
    linkUp(LinkType::ParentOf, $father, Person::ofPage($page));
    linkUp(LinkType::ParentOf, $grandfather, $father);
    linkUp(LinkType::ParentOf, relativeOn($page, ['name_bn' => 'সেলিম']), relativeOn($page));
    $member = memberOf($page);
    $page->people()->where('name_bn', 'কামাল হোসেন')->update(['user_id' => $member->id]);
    Person::ofPage($page)->update(['gender' => Gender::Male]);

    actingAs($member)->get(route('memorials.family', $page))->assertSee(__('tree.words_question'))->assertSee('দাদা');
    actingAs($member)->from(route('memorials.family', $page))->post(route('kin-words'), ['kin_words' => 'thakurda'])->assertRedirect(route('memorials.family', $page));
    actingAs($member->refresh())->get(route('memorials.family', $page))->assertDontSee(__('tree.words_question'))->assertSee('ঠাকুরদা');
    actingAs($member)->post(route('kin-words'), ['kin_words' => 'other'])->assertSessionHasErrors('kin_words');
});

it('gives a visitor the words of the page\'s owner', function () {
    $page = malek();
    $father = relativeOn($page);
    linkUp(LinkType::ParentOf, $father, Person::ofPage($page));
    linkUp(LinkType::ParentOf, relativeOn($page), $father);
    $page->owner?->update(['kin_words' => null]);
    ownerOf($page)->forceFill(['kin_words' => 'thakurda'])->save();

    get(route('memorials.family', [$page, 'person' => $father->slug]))->assertOk();
    expect(FamilyTree::open($page->refresh(), null)->labels(Person::ofPage($page)))->toContain('ঠাকুরদা');
});

it('asks someone who came by invitation, once, about their mother\'s side', function () {
    $page = malek();
    $member = memberOf($page, ['invited_by' => $page->owner_id]);
    $member->forceFill(['kin_words' => 'dada'])->save();
    $kamal = personNamed('কামাল হোসেন');

    actingAs($member)->get(route('memorials.family', $page))->assertDontSee(__('tree.side_question'));
    $kamal->update(['user_id' => $member->id]);
    actingAs($member)->get(route('memorials.family', $page))->assertSee(__('tree.side_question'));
    actingAs($member)->post(route('memorials.family.side', $page), ['yes' => '1'])
        ->assertRedirect(route('memorials.family.add', [$page, 'to' => $kamal->slug, 'as' => 'mother']));
    actingAs($member)->get(route('memorials.family', $page))->assertDontSee(__('tree.side_question'));
});

it('shows in the list of brothers and sisters who has a page', function () {
    $page = malek();
    $hasan = personNamed('হাসান মাহমুদ');
    $other = Memorial::factory()->create(['owner_id' => $page->owner_id]);
    linkUp(LinkType::ParentOf, Person::ofPage($page), Person::ofPage($other));
    // What follows the heading; nothing when there is no list.
    $list = fn (): string => explode(__('tree.siblings'), (string) get(route('memorials.family', [$page, 'person' => $hasan->slug]))->assertOk()->getContent(), 2)[1] ?? '';

    expect($list())->toContain(__('tree.state_page'));
    $other->update(['visibility' => Visibility::Family]);
    expect(str_contains($list(), __('tree.state_page')))->toBeFalse();
});

it('draws the close family in the look of the whole tree: a circle is living, a leaf has passed away', function () {
    $page = malek();
    $row = fn (string $html, string $name): string => Str::afterLast(Str::before($html, $name), '<a ');
    $family = (string) actingAs(ownerOf($page))->get(route('memorials.family', $page))->assertOk()->getContent();

    expect($row($family, 'কামাল হোসেন'))->toContain('kin-tile')
        ->and(str_contains($row($family, 'কামাল হোসেন'), 'is-passed'))->toBeFalse()
        ->and($row($family, 'হাসান মাহমুদ'))->toContain('kin-tile is-passed')
        ->and(str_contains($family, 'class="wreath"'))->toBeFalse();

    $own = fn (string $name): string => (string) actingAs(ownerOf($page))->get(route('people.show', personNamed($name)))->assertOk()->getContent();
    expect($own('হাসান মাহমুদ'))->toContain('kin-face is-passed')
        ->and($own('কামাল হোসেন'))->toContain('class="kin-face"');
});
