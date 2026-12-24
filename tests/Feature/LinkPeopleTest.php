<?php

use App\Actions\LinkPeople;
use App\Enums\LinkType;
use App\Models\FamilyLink;
use App\Models\Memorial;
use App\Models\Person;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Link two people as the owner of the first one's page. */
function joinUp(LinkType $type, Person $from, Person $to): FamilyLink
{
    return app(LinkPeople::class)->handle($type, $from, $to, $from->home->owner ?? User::factory()->create());
}

function expectRefused(string $why, LinkType $type, Person $from, Person $to): void
{
    expect(fn () => joinUp($type, $from, $to))->toThrow(ValidationException::class, __('tree.errors.'.$why));
}

it('joins a parent and a child, approved and once only', function () {
    $page = familyPage();
    [$father, $child] = [relativeOn($page), relativeOn($page)];

    $link = joinUp(LinkType::ParentOf, $father, $child);
    joinUp(LinkType::ParentOf, $father, $child);

    expect(FamilyLink::query()->count())->toBe(1)
        ->and($link->approved_at)->not->toBeNull()
        ->and([$link->from_person_id, $link->to_person_id])->toBe([$father->id, $child->id]);
});

it('keeps spouses the smaller id first, however they are given, and allows more than one', function () {
    $page = familyPage();
    [$a, $b, $c] = [relativeOn($page), relativeOn($page), relativeOn($page)];

    joinUp(LinkType::SpouseOf, $b, $a);
    joinUp(LinkType::SpouseOf, $a, $b);
    joinUp(LinkType::SpouseOf, $c, $a);

    expect(FamilyLink::query()->orderBy('id')->get()->map(fn ($link) => [$link->from_person_id, $link->to_person_id])->all())
        ->toBe([[$a->id, $b->id], [$a->id, $c->id]]);
});

it('refuses someone as their own relative', function () {
    $page = familyPage();
    $person = relativeOn($page);

    expectRefused('self', LinkType::SpouseOf, $person, $person);
});

it('refuses a third parent', function () {
    $page = familyPage();
    $child = relativeOn($page);
    joinUp(LinkType::ParentOf, relativeOn($page), $child);
    joinUp(LinkType::ParentOf, relativeOn($page), $child);

    expectRefused('two_parents', LinkType::ParentOf, relativeOn($page), $child);
});

it('refuses anyone as their own ancestor, however far up', function () {
    $page = familyPage();
    [$great, $grand, $parent, $child] = [relativeOn($page), relativeOn($page), relativeOn($page), relativeOn($page)];
    joinUp(LinkType::ParentOf, $great, $grand);
    joinUp(LinkType::ParentOf, $grand, $parent);
    joinUp(LinkType::ParentOf, $parent, $child);

    expectRefused('mismatch', LinkType::ParentOf, $child, $great);
    expectRefused('mismatch', LinkType::ParentOf, $grand, $great);
});

it('refuses a parent and child as spouses, either way round', function () {
    $page = familyPage();
    [$parent, $child, $wife, $husband] = [relativeOn($page), relativeOn($page), relativeOn($page), relativeOn($page)];
    joinUp(LinkType::ParentOf, $parent, $child);
    joinUp(LinkType::SpouseOf, $wife, $husband);

    expectRefused('mismatch', LinkType::SpouseOf, $child, $parent);
    expectRefused('mismatch', LinkType::ParentOf, $wife, $husband);
    expectRefused('mismatch', LinkType::ParentOf, $husband, $wife);
});

it('refuses a parent born after the child only when both years are sure', function () {
    $page = familyPage();
    $child = relativeOn($page, ['birth_year' => 1950]);

    expectRefused('parent_younger', LinkType::ParentOf, relativeOn($page, ['birth_year' => 1951]), $child);
    joinUp(LinkType::ParentOf, relativeOn($page, ['birth_year' => 1951, 'birth_about' => true]), $child);

    expect(FamilyLink::query()->count())->toBe(1);
});

it('takes the year from the page when a person has one', function () {
    $page = familyPage();
    $born1948 = Person::ofPage($page);
    $born1948->update(['birth_year' => 1900]);

    expectRefused('parent_younger', LinkType::ParentOf, $born1948, relativeOn($page, ['birth_year' => 1940]));
});

it('joins two pages only when one person looks after both', function () {
    $page = familyPage();
    $root = Person::ofPage($page);
    $mine = Person::ofPage(familyPage(['owner_id' => $page->owner_id]));
    $theirs = Person::ofPage(familyPage());

    joinUp(LinkType::SpouseOf, $root, $mine);
    expectRefused('other_page', LinkType::SpouseOf, $root, $theirs);

    // Two pages nobody looks after have no owner in common.
    $orphans = [Person::ofPage(Memorial::factory()->create()), Person::ofPage(Memorial::factory()->create())];
    expectRefused('other_page', LinkType::SpouseOf, ...$orphans);
});

it('joins someone added on a person\'s own page to that person', function () {
    $page = familyPage();
    $own = familyPage();
    $person = relativeOn($page, ['memorial_id' => $own->id]);
    $addedThere = relativeOn($own);

    joinUp(LinkType::ParentOf, $addedThere, $person);

    expect(FamilyLink::query()->count())->toBe(1);
});

it('locks the page before it looks at the rules', function () {
    $page = familyPage();
    [$father, $child] = [relativeOn($page), relativeOn($page)];
    $owner = $page->owner ?? User::factory()->create();
    DB::enableQueryLog();

    app(LinkPeople::class)->handle(LinkType::ParentOf, $father, $child, $owner);

    $queries = array_column(DB::getQueryLog(), 'query');
    expect($queries[0])->toContain('"memorials"')->toContain('for update');
});
