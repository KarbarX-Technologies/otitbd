<?php

use App\Enums\LinkType;
use App\Models\Memorial;
use App\Models\Occasion;
use App\Models\Person;
use App\Models\User;
use App\Support\FamilyTree;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

beforeEach(fn () => config()->set('features.family_tree', true));

/**
 * The maker with a father, his brother, a mother, her sister, a wife, her brother and a sister of
 * one's own, all living, adult and on the list.
 *
 * @return array{page: Memorial, occasion: Occasion, people: array<string, Person>}
 */
function guestsOfAllSides(): array
{
    $page = familyPage();
    $p = ['grandfather' => Person::ofPage($page)];
    $p['grandfather']->update(['gender' => 'male']);
    foreach (['father' => 'male', 'uncle' => 'male', 'mother' => 'female', 'nana' => 'male', 'aunt' => 'female', 'me' => 'male', 'sister' => 'female',
        'wife' => 'female', 'wifes-father' => 'male', 'wifes-brother' => 'male'] as $key => $gender) {
        $p[$key] = relativeOn($page, ['name_bn' => "নমুনা $key", 'gender' => $gender, 'is_living' => $key !== 'nana', 'birth_year' => 1970]);
    }
    foreach ([['grandfather', 'father'], ['grandfather', 'uncle'], ['nana', 'mother'], ['nana', 'aunt'], ['father', 'me'], ['mother', 'me'], ['father', 'sister'], ['mother', 'sister'],
        ['wifes-father', 'wife'], ['wifes-father', 'wifes-brother']] as [$parent, $child]) {
        linkUp(LinkType::ParentOf, $p[$parent], $p[$child]);
    }
    linkUp(LinkType::SpouseOf, $p['father'], $p['mother']);
    linkUp(LinkType::SpouseOf, $p['me'], $p['wife']);
    $p['me']->update(['user_id' => $page->owner_id]);

    $occasion = Occasion::factory()->create(['user_id' => $page->owner_id, 'memorial_id' => $page->id, 'held_on' => '2027-02-12', 'note' => 'বৌভাত আলাদা']);
    foreach (['uncle', 'aunt', 'wife', 'wifes-brother', 'sister'] as $key) {
        $occasion->guests()->create(['person_id' => $p[$key]->id]);
    }

    return ['page' => $page, 'occasion' => $occasion, 'people' => $p];
}

it('knows the side of the family each person is on', function () {
    ['page' => $page, 'people' => $p] = guestsOfAllSides();
    $sides = FamilyTree::open($page, $page->owner)->sides();

    foreach (['father' => 'father', 'uncle' => 'father', 'grandfather' => 'father', 'mother' => 'mother', 'aunt' => 'mother', 'wife' => 'wife', 'wifes-father' => 'wife',
        'wifes-brother' => 'wife', 'sister' => 'own', 'me' => 'own'] as $key => $side) {
        expect($sides[$p[$key]->id])->toBe($side, $key);
    }
    $p['father']->update(['gender' => null]);
    expect(FamilyTree::open($page, $page->owner)->sides()[$p['uncle']->id])->toBe('parent');

    $p['me']->update(['user_id' => null]);
    expect(FamilyTree::open($page, $page->owner)->sides())->toBe([]);
});

it('prints the guests by side, with Bengali numerals and blank rows for others', function () {
    ['occasion' => $occasion, 'people' => $p] = guestsOfAllSides();
    $p['uncle']->update(['phone' => '+8801700000000']);

    $page = actingAs($occasion->user)->get(route('occasions.print', $occasion))->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')->assertSee('content="noindex"', false)
        ->assertSeeTextInOrder(['বোনের বিয়ে', '১২ ফেব্রু', '২০২৭', '৫ জন অতিথি', 'বাবার দিক', 'নমুনা uncle', 'চাচা', '০১৭০০০০০০০০', 'মায়ের দিক', 'নমুনা aunt', 'স্ত্রীর দিক', 'নমুনা wife', 'নিজের দিক', 'নমুনা sister', 'আরও অতিথি']);
    expect(substr_count((string) $page->getContent(), 'data-blank-row'))->toBe(10)
        // Everyone but the uncle has an empty place for a number.
        ->and(substr_count((string) $page->getContent(), 'data-no-phone'))->toBe(4);

    get(route('occasions.show', $occasion))->assertOk()->assertSeeTextInOrder(['বাবার দিক', 'মায়ের দিক', 'স্ত্রীর দিক', 'নিজের দিক'])->assertSee(route('occasions.print', $occasion), false);
});

it('leaves out someone who has passed away since', function () {
    ['occasion' => $occasion, 'people' => $p] = guestsOfAllSides();
    $p['aunt']->update(['is_living' => false]);

    actingAs($occasion->user)->get(route('occasions.print', $occasion))->assertOk()
        ->assertDontSeeText('নমুনা aunt')->assertDontSeeText('মায়ের দিক')->assertSeeText('৪ জন অতিথি');
    get(route('occasions.show', $occasion))->assertSeeText('নমুনা aunt');
});

it('prints notes only when asked', function () {
    ['occasion' => $occasion, 'people' => $p] = guestsOfAllSides();
    $occasion->guests()->where('person_id', $p['uncle']->id)->sole()->update(['note' => 'নিরামিষ খান']);
    actingAs($occasion->user);

    get(route('occasions.print', $occasion))->assertOk()->assertDontSeeText('নিরামিষ খান')->assertDontSeeText('বৌভাত আলাদা');
    get(route('occasions.print', [$occasion, 'notes' => 1]))->assertOk()->assertSeeText('নিরামিষ খান')->assertSeeText('বৌভাত আলাদা');
});

it('prints no number that the tree would not show', function (Closure $change) {
    ['occasion' => $occasion, 'people' => $p] = guestsOfAllSides();
    $p['uncle']->update(['phone' => '+8801700000000']);
    $change($p['uncle']);

    $html = (string) actingAs($occasion->user)->get(route('occasions.print', [$occasion, 'notes' => 1]))->assertOk()->getContent();
    foreach (['১৭০০০০০০০০', '1700000000'] as $number) {
        expect(str_contains($html, $number))->toBeFalse();
    }
})->with([
    'a child' => [fn (Person $person) => $person->update(['birth_year' => now()->year - 10])],
    'an age that is not known' => [fn (Person $person) => $person->update(['birth_year' => null])],
    'taken away since' => [fn (Person $person) => $person->update(['phone' => null])],
    'of a page the maker is not family of' => [function (Person $person) {
        // Saving a new home page would delete the number; put it back as that family would.
        $person->update(['home_memorial_id' => Memorial::factory()->create(['owner_id' => User::factory()->create()->id])->id]);
        $person->update(['phone' => '+8801700000000']);
    }],
]);

it('is one group with a hint when the maker has not said who they are', function () {
    ['occasion' => $occasion, 'people' => $p] = guestsOfAllSides();
    $p['me']->update(['user_id' => null]);

    actingAs($occasion->user)->get(route('occasions.print', $occasion))->assertOk()->assertSeeText('নমুনা uncle')->assertDontSeeText('বাবার দিক');
    get(route('occasions.show', $occasion))->assertOk()->assertSeeText('এটি আমি');
});

it('prints for nobody but the maker', function () {
    ['page' => $page, 'occasion' => $occasion] = guestsOfAllSides();
    get(route('occasions.print', $occasion))->assertRedirect(route('login'));
    actingAs(memberOf($page))->get(route('occasions.print', $occasion))->assertNotFound();
    actingAs(User::factory()->create(['is_admin' => true]))->get(route('occasions.print', $occasion))->assertNotFound();
});
