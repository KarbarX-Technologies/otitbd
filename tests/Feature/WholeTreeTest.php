<?php

use App\Enums\LinkType;
use App\Models\Memorial;
use App\Models\Person;
use App\Models\User;
use App\Support\FamilyTree;
use App\Support\PersonWords;
use App\Support\TreeLayout;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

beforeEach(fn () => config()->set('features.family_tree', true));

function layoutOf(Memorial $page, ?Person $chosen = null, ?Person $top = null): TreeLayout
{
    $tree = FamilyTree::open($page, null);

    return new TreeLayout($tree, $chosen ?? $tree->root ?? throw new RuntimeException('no tree'), $top);
}

/** Cards of one generation never touch, and nobody stands in two of them. */
function expectTidy(TreeLayout $layout): void
{
    foreach (collect($layout->cards)->groupBy('x') as $column) {
        $free = 0;
        foreach ($column->sortBy('y') as $card) {
            expect($card['y'])->toBeGreaterThanOrEqual($free);
            $free = $card['y'] + count($card['people']) * TreeLayout::ROW + 2 + TreeLayout::GAP;
        }
        expect($free - TreeLayout::GAP)->toBeLessThanOrEqual($layout->height);
    }
    $drawn = collect($layout->cards)->where('pointer', false)->flatMap(fn (array $card): array => array_map(fn (Person $person): int => $person->id, $card['people']));
    expect($drawn->duplicates()->all())->toBe([])
        ->and($layout->lines)->toHaveCount(count($layout->cards) - 1);
}

/** @param array<string, mixed> $block */
function headOf(array $block): int
{
    return $block['person']->id;
}

it('draws one person alone', function () {
    $page = Memorial::factory()->create();
    Person::ofPage($page);

    $layout = layoutOf($page);
    expectTidy($layout);
    expect($layout->cards)->toHaveCount(1)->and($layout->branches)->toBe([])->and($layout->open)->toBeNull()->and($layout->generations)->toBe(1);
});

it('starts from the eldest on the father\'s side, with a way to the mother\'s', function () {
    $page = Memorial::factory()->create();
    $root = Person::ofPage($page);
    [$father, $grandfather] = [relativeOn($page), relativeOn($page)];
    $mother = relativeOn($page, ['gender' => 'female']);
    $mothersFather = relativeOn($page);
    foreach ([[$father, $root], [$mother, $root], [$grandfather, $father], [$mothersFather, $mother]] as [$parent, $child]) {
        linkUp(LinkType::ParentOf, $parent, $child);
    }
    linkUp(LinkType::SpouseOf, $father, $mother);

    $layout = layoutOf($page);
    expectTidy($layout);
    expect($layout->top->id)->toBe($grandfather->id)
        ->and($layout->generations)->toBe(3)
        ->and($layout->count())->toBe(4)
        ->and($layout->otherFamily($mother)?->id)->toBe($mothersFather->id)
        ->and($layout->otherFamily($father))->toBeNull();

    $other = layoutOf($page, $mother, $mothersFather);
    expect($other->top->id)->toBe($mothersFather->id)->and($other->isOwnSide())->toBeFalse()->and($other->has($father))->toBeTrue();
    // Someone who is only on the other side brings that side with them.
    expect(layoutOf($page, $mothersFather)->top->id)->toBe($mothersFather->id);
});

it('starts on the side of the partner when no parents are known', function () {
    ['page' => $page, 'people' => $people] = thirtyRelatives(familyPage());
    $tree = FamilyTree::open($page, $page->owner);
    $layout = new TreeLayout($tree, $people['me']);

    expectTidy($layout);
    expect($layout->top->id)->toBe($people['grandfather']->id)
        ->and($layout->count())->toBe(30)
        ->and($layout->generations)->toBe(4)
        ->and(array_map(headOf(...), $layout->branches))->toBe(array_map(fn (string $key): int => $people[$key]->id, ['a', 'b', 'c', 'd', 'e', 'f', 'g']))
        ->and($layout->open === null ? null : headOf($layout->open))->toBe($people['b']->id)
        ->and($layout->peopleOf($layout->branches[1]))->toHaveCount(6);
});

it('opens the branch of the one chosen, and only that', function () {
    ['page' => $page, 'people' => $people] = thirtyRelatives(familyPage());
    $tree = FamilyTree::open($page, $page->owner);
    foreach (['a3' => 'a', 'c-wife' => 'c', 'g' => 'g'] as $chosen => $branch) {
        $layout = new TreeLayout($tree, $people[$chosen]);
        expectTidy($layout);
        $grandchildren = collect($layout->cards)->where('generation', 2)->flatMap(fn (array $card): array => $card['people']);
        expect($layout->open === null ? null : headOf($layout->open))->toBe($people[$branch]->id)
            ->and($grandchildren)->toHaveCount(['a' => 7, 'c' => 4, 'g' => 0][$branch]);
    }
});

it('gives each of two spouses their own children', function () {
    $page = Memorial::factory()->create();
    $root = Person::ofPage($page);
    [$first, $second, $a, $b, $c] = [relativeOn($page), relativeOn($page), relativeOn($page), relativeOn($page), relativeOn($page)];
    linkUp(LinkType::SpouseOf, $root, $first);
    linkUp(LinkType::SpouseOf, $root, $second);
    foreach ([[$root, $a], [$first, $a], [$root, $b], [$second, $b], [$root, $c]] as [$parent, $child]) {
        linkUp(LinkType::ParentOf, $parent, $child);
    }

    $layout = layoutOf($page);
    expectTidy($layout);
    expect(array_map(fn (array $group): array => [$group['partner']?->id, array_map(headOf(...), $group['children'])], $layout->root['groups']))
        ->toBe([[$first->id, [$a->id]], [$second->id, [$b->id]], [null, [$c->id]]]);
    // Each line leaves from the row of the child's own parents.
    $starts = array_map(fn (array $line): string => explode('C', $line['path'])[0], $layout->lines);
    expect(array_unique($starts))->toHaveCount(3);
    get(route('memorials.family.tree', $page))->assertOk();
});

it('draws married cousins once, with a row that points to them', function () {
    $page = Memorial::factory()->create();
    $root = Person::ofPage($page);
    [$one, $two, $he, $she, $child] = [relativeOn($page), relativeOn($page), relativeOn($page), relativeOn($page, ['gender' => 'female']), relativeOn($page)];
    foreach ([[$root, $one], [$root, $two], [$one, $he], [$two, $she], [$he, $child], [$she, $child]] as [$parent, $to]) {
        linkUp(LinkType::ParentOf, $parent, $to);
    }
    linkUp(LinkType::SpouseOf, $he, $she);

    $layout = layoutOf($page, $two);
    expectTidy($layout);
    $pointers = collect($layout->cards)->where('pointer', true);
    expect($pointers)->toHaveCount(1)
        ->and($pointers->first()['people'][0]->id ?? null)->toBe($she->id)
        ->and($layout->count())->toBe(6);
    get(route('memorials.family.tree', [$page, 'person' => $two->slug]))->assertOk()->assertSee(__('tree.elsewhere'));
});

it('ends even if the links go round in a circle', function () {
    $page = Memorial::factory()->create();
    $root = Person::ofPage($page);
    $other = relativeOn($page);
    linkUp(LinkType::ParentOf, $root, $other);
    linkUp(LinkType::ParentOf, $other, $root);

    expect(layoutOf($page)->count())->toBe(2);
});

it('shows a stranger the drawing without the living', function () {
    $page = Memorial::factory()->create(['name_bn' => 'আব্দুল মালেক']);
    $root = Person::ofPage($page);
    linkUp(LinkType::ParentOf, $root, relativeOn($page, ['name_bn' => 'হাসান মাহমুদ']));
    linkUp(LinkType::ParentOf, $root, $kamal = relativeOn($page, ['name_bn' => 'কামাল হোসেন', 'is_living' => true]));

    get(route('memorials.family.tree', $page))->assertOk()
        ->assertSee('হাসান মাহমুদ')->assertSee('২ প্রজন্ম, ২ জন')->assertSee('প্রয়াত ২')->assertDontSee('জীবিত')
        ->assertDontSee('কামাল')->assertDontSee($kamal->slug);
    get(route('memorials.family.tree', [$page, 'person' => $kamal->slug]))->assertNotFound();
});

it('draws 500 people over many generations in under 20 queries', function () {
    $page = Memorial::factory()->create();
    $root = Person::ofPage($page);
    $rows = Person::factory()->count(499)->make(['home_memorial_id' => $page->id])
        ->map(fn (Person $person, int $i) => $person->getAttributes() + ['slug' => sprintf('slug%022d', $i), 'created_at' => now(), 'updated_at' => now()]);
    Person::query()->insert($rows->all());
    $ids = Person::query()->orderBy('id')->pluck('id');
    // Everyone has up to three children.
    DB::table('family_links')->insert($ids->skip(1)->map(fn (int $id, int $i) => [
        'type' => 'parent_of', 'from_person_id' => $ids[intdiv($i - 1, 3)], 'to_person_id' => $id, 'approved_at' => now(),
    ])->values()->all());
    DB::enableQueryLog();

    $response = get(route('memorials.family.tree', $page))->assertOk();

    expect(count(DB::getQueryLog()))->toBeLessThan(20)
        ->and((string) $response->getContent())->toContain('৫০০ জন');
    expectTidy(layoutOf($page));
});

/**
 * The phone's drawing alone.
 *
 * @param  array<string, string>  $query
 */
function phoneTree(Memorial $page, ?User $viewer, array $query = []): string
{
    if ($viewer !== null) {
        actingAs($viewer);
    }

    return Str::betweenFirst((string) get(route('memorials.family.tree', [$page, ...$query]))->assertOk()->getContent(), 'data-tree-phone', '<!-- /phone -->');
}

/** @return list<string> the folds that are open, by the person and the partner whose children they hold */
function openFolds(string $html): array
{
    preg_match_all('/<details data-fold="([^"]*)"\s+open\s/', $html, $found);

    return $found[1];
}

it('opens only the way to the viewer and their own children on a phone', function () {
    ['page' => $page, 'people' => $people] = thirtyRelatives(familyPage());
    $people['b2']->update(['user_id' => $page->owner_id]);
    linkUp(LinkType::ParentOf, $people['b2'], $child = relativeOn($page, ['name_bn' => 'আমার মেয়ে', 'is_living' => true]));
    $fold = fn (string $one, string $two): string => $people[$one]->slug.'-'.$people[$two]->slug;
    $mine = [$fold('grandfather', 'grandmother'), $fold('b', 'b-wife'), $people['b2']->slug.'-'];

    expect(openFolds(phoneTree($page, $page->owner)))->toBe($mine)
        // Someone in another branch is not hidden in a closed one.
        ->and(openFolds(phoneTree($page, $page->owner, ['person' => $people['a3']->slug])))
        ->toEqualCanonicalizing([...$mine, $fold('a', 'a-wife')]);

    $layout = new TreeLayout(FamilyTree::open($page, $page->owner), $people['a3']);
    $own = fn (Person $person): bool => $layout->isOwnLine($person);
    expect(array_map($own, [$people['grandfather'], $people['b'], $people['b2'], $child]))->toBe([true, true, true, true])
        ->and(array_map($own, [$people['a'], $people['a3'], $people['b1'], $people['son']]))->toBe([false, false, false, false]);
});

it('follows the person of the page for someone who is not in the tree', function () {
    ['page' => $page, 'people' => $people] = thirtyRelatives(familyPage(['name_bn' => 'নমুনা মানুষ']));
    $html = phoneTree($page, $page->owner);

    // The person of the page stands beside b1, whose line it is, and their child goes on from both.
    expect(openFolds($html))->toBe([$people['grandfather']->slug.'-'.$people['grandmother']->slug, $people['b']->slug.'-'.$people['b-wife']->slug, $people['b1']->slug.'-'.$people['me']->slug])
        ->and(str_contains($html, 'is-you'))->toBeFalse();
    get(route('memorials.family.tree', $page))->assertDontSee(__('tree.your_line'))->assertSee('নমুনা মানুষের বংশধারা');
});

it('puts couples first on a phone and pairs up those with no family of their own', function () {
    ['page' => $page, 'people' => $people] = thirtyRelatives(familyPage());
    $html = phoneTree($page, $page->owner);
    $at = fn (string $key): int => (int) strpos($html, 'id="p-'.$people[$key]->slug.'"');

    expect($at('d'))->toBeLessThan($at('e'))->and($at('e'))->toBeLessThan($at('f'))->and($at('f'))->toBeLessThan($at('g'))
        // The blood relative on the left, whoever they are.
        ->and($at('b1'))->toBeLessThan($at('me'))
        ->and($html)->toContain('৭ সন্তান · ২য় প্রজন্ম')->toContain('২ সন্তান · ৩য় প্রজন্ম')
        ->and(str_contains($html, '০ সন্তান'))->toBeFalse();
});

it('gives each of two wives her own row and children on a phone', function () {
    $page = familyPage();
    $root = Person::ofPage($page);
    [$first, $second, $a, $b, $c] = [relativeOn($page), relativeOn($page), relativeOn($page), relativeOn($page), relativeOn($page)];
    linkUp(LinkType::SpouseOf, $root, $first);
    foreach ([[$root, $a], [$first, $a], [$root, $b], [$second, $b], [$root, $c]] as [$parent, $child]) {
        linkUp(LinkType::ParentOf, $parent, $child);
    }
    $html = phoneTree($page, $page->owner);
    $order = array_map(fn (string $needle): int => (int) strpos($html, $needle), [
        'data-fold="'.$root->slug.'-"', 'id="p-'.$c->slug.'"',
        'id="p-'.$first->slug.'"', 'data-fold="'.$root->slug.'-'.$first->slug.'"', 'id="p-'.$a->slug.'"',
        'id="p-'.$second->slug.'"', 'data-fold="'.$root->slug.'-'.$second->slug.'"', 'id="p-'.$b->slug.'"',
    ]);
    $sorted = $order;
    sort($sorted);

    expect($order)->toBe($sorted)->and($order[0])->toBeGreaterThan(0)
        // Rings only for the marriage that is recorded.
        ->and(substr_count($html, 'class="kin-rings"'))->toBe(1);
});

it('stops stepping in after six generations on a phone', function () {
    $page = familyPage();
    $up = Person::ofPage($page);
    foreach (range(2, 9) as $generation) {
        linkUp(LinkType::ParentOf, $up, $next = relativeOn($page));
        $up = $next;
    }

    expect(substr_count(phoneTree($page, $page->owner), 'is-level'))->toBe(3);
});

it('never tells a stranger about the living on a phone', function () {
    $page = Memorial::factory()->create();
    $root = Person::ofPage($page);
    linkUp(LinkType::ParentOf, $root, relativeOn($page, ['name_bn' => 'হাসান মাহমুদ']));
    linkUp(LinkType::ParentOf, $root, $kamal = relativeOn($page, ['name_bn' => 'কামাল হোসেন', 'is_living' => true]));
    $html = phoneTree($page, null);

    expect($html)->toContain('হাসান মাহমুদ')->toContain('১ সন্তান')
        ->and(str_contains($html, 'কামাল'))->toBeFalse()
        ->and(str_contains($html, $kamal->slug))->toBeFalse();
});

it('finds people by name, only among those the visitor may see', function () {
    ['page' => $page, 'people' => $people] = thirtyRelatives(Memorial::factory()->create(['owner_id' => User::factory()->create()->id]));
    $people['c-wife']->update(['name_bn' => 'মায়মুনা', 'name_en' => 'Maymuna']);
    $people['a1']->update(['name_bn' => 'মায়া']);
    $names = fn ($user, string $typed): array => FamilyTree::open($page, $user)->named($typed)->pluck('slug')->all();

    // য় as two letters and as one.
    expect($names($page->owner, "মা\u{09AF}\u{09BC}"))->toBe([$people['c-wife']->slug, $people['a1']->slug])
        ->and($names($page->owner, "মা\u{09DF}"))->toHaveCount(2)
        ->and($names($page->owner, 'MAYMUNA'))->toBe([$people['c-wife']->slug])
        ->and($names($page->owner, ' '))->toBe([])
        ->and($names(null, 'মায়'))->toBe([]);

    actingAs($page->owner)->get(route('memorials.family.tree', [$page, 'q' => 'মায়া']))->assertOk()->assertSee($people['a1']->slug);
    get(route('memorials.family.tree', [$page, 'q' => 'কেউ না']))->assertOk()->assertSee(__('tree.search_none'));
});

it('leads back to the viewer when they are in the tree', function () {
    ['page' => $page, 'people' => $people] = thirtyRelatives(familyPage());
    actingAs($page->owner)->get(route('memorials.family.tree', $page))->assertDontSee(__('tree.to_me'));

    $people['a2']->update(['user_id' => $page->owner_id]);
    actingAs($page->owner)->get(route('memorials.family.tree', [$page, 'person' => $people['c1']->slug]))
        ->assertSee(__('tree.to_me'))->assertSee('person='.$people['a2']->slug.'&view=branch');
});

it('knows the line of descent to everyone, in people and in words', function () {
    ['page' => $page, 'people' => $people] = thirtyRelatives(familyPage(['name_bn' => 'নমুনা মানুষ']));
    $tree = FamilyTree::open($page, $page->owner);
    $layout = new TreeLayout($tree, $people['me']);
    $words = new PersonWords($tree, []);
    $line = fn (string $key): string => implode(' › ', $words->steps($layout, $people[$key]));

    expect($line('grandfather'))->toBe('দাদু এক')
        ->and($line('grandmother'))->toBe('দাদু এক ও দাদি এক')
        ->and($line('g'))->toBe('দাদু এক ও দাদি এক › শাখা g')
        ->and($line('b-wife'))->toBe('দাদু এক ও দাদি এক › শাখা b ও বধূ b')
        ->and($line('b2'))->toBe('দাদু এক ও দাদি এক › শাখা b › সন্তান b2')
        ->and($line('me'))->toBe('দাদু এক ও দাদি এক › শাখা b › সন্তান b1 ও নমুনা মানুষ')
        ->and($line('son'))->toBe('দাদু এক ও দাদি এক › শাখা b › সন্তান b1 › ছোট খোকা');

    actingAs($page->owner)->get(route('memorials.family.tree', [$page, 'person' => $people['son']->slug]))
        ->assertSee($line('son'))
        ->assertSee(implode(' ', array_map(fn (string $key): string => $people[$key]->slug, ['grandfather', 'grandmother', 'b', 'b1', 'son'])));
});

it('tells about the chosen person, and leaves out what is not recorded', function () {
    ['page' => $page, 'people' => $people] = thirtyRelatives(familyPage());
    $panel = fn (string $key): string => (string) Str::betweenFirst((string) actingAs($page->owner)
        ->get(route('memorials.family.tree', [$page, 'person' => $people[$key]->slug]))->assertOk()->getContent(), 'aria-labelledby="chosen-name"', '</section>');

    expect($panel('a'))->toContain('শাখা a')->toContain(__('tree.age_now'))
        // Every child by name here, not only the first few.
        ->toContain('সন্তান a1, সন্তান a2, সন্তান a3, সন্তান a4, সন্তান a5, সন্তান a6 ও সন্তান a7')
        ->toContain('বাবা-মা দাদু এক ও দাদি এক।')->toContain('স্ত্রী বধূ a।')->toContain(__('tree.siblings_fact'));
    expect($panel('grandfather'))->toContain('আনু. ৮২')->toContain(__('tree.age_lived'));

    $people['g']->update(['birth_year' => null]);
    $alone = $panel('g');
    expect(str_contains($alone, __('tree.age_now')))->toBeFalse()
        ->and(str_contains($alone, __('tree.children_fact')))->toBeFalse()
        ->and($alone)->toContain(__('tree.siblings_fact'));
});

it('keeps the generation directory and live search within the visible family', function () {
    $page = Memorial::factory()->create(['owner_id' => User::factory()->create()->id]);
    $root = Person::ofPage($page);
    $hidden = relativeOn($page, ['name_bn' => 'ব্যক্তিগত নাম', 'is_living' => true]);
    linkUp(LinkType::ParentOf, $root, $hidden);
    linkUp(LinkType::ParentOf, $root, relativeOn($page));
    $url = route('memorials.family.tree', $page);
    $headers = ['X-Tree-Search' => 'results'];
    get($url)->assertOk()->assertSee('data-generations')->assertSee('data-tree-center')
        ->assertDontSee($hidden->slug)->assertDontSeeText($hidden->name_bn)->assertDontSee(route('occasions.create'), false);
    $search = $url.'?'.http_build_query(['q' => $hidden->name_bn]);
    get($search, $headers)->assertOk()->assertSeeText(__('tree.search_none'))->assertDontSee('data-tree-columns');
    actingAs($page->owner)->get($search, $headers)->assertOk()->assertSeeText($hidden->name_bn)->assertSee('person='.$hidden->slug);
});

it('lets a viewer follow a family relationship through the selected person to their children', function () {
    ['page' => $page, 'people' => $people] = thirtyRelatives(familyPage());
    $people['a2']->update(['user_id' => $page->owner_id]);
    $tree = FamilyTree::open($page, $page->owner);
    $selected = $people['b'];
    $child = $people['b1'];
    $layout = new TreeLayout($tree, $selected);
    $html = (string) actingAs($page->owner)->get($layout->url($selected))->assertOk()
        ->assertSeeText(__('find.yours', ['relation' => $tree->labels($selected)[$selected->id]]))
        ->assertSee('data-search-menu')->getContent();

    $path = Str::betweenFirst($html, 'data-relationship', '</details>');
    expect($path)->toContain($people['a2']->slug, $people['a']->slug, $selected->slug);
    $children = Str::betweenFirst($html, 'data-relatives-group="children"', 'data-relatives-group="parents_group"');
    expect($children)->toContain(e($layout->url($child)), $child->name_bn);
    get($layout->url($child))->assertOk()->assertSee('data-chosen="'.$child->slug.'"', false);
});

it('focuses on the viewer by default and offers two generations in either direction', function () {
    ['page' => $page, 'people' => $people] = thirtyRelatives(familyPage());
    $people['b1']->update(['user_id' => $page->owner_id]);
    $child = relativeOn($page);
    linkUp(LinkType::ParentOf, $people['son'], $child);
    $html = (string) actingAs($page->owner)->get(route('memorials.family.tree', $page))->assertOk()
        ->assertSee('data-mode="focus"', false)->assertDontSee('data-viewport')
        ->assertSee('mode=descendants')->assertSee('mode=whole')->getContent();
    $focus = Str::betweenFirst($html, 'data-focus>', '<template');
    expect($focus)->toContain($people['grandfather']->slug, $people['b']->slug, $people['son']->slug, $child->slug);
    expect($focus)->not->toContain($people['a2']->slug);
});

it('maps all visible branches while withholding private relatives and keeps link keys', function () {
    $page = Memorial::factory()->linkOnly()->create(['owner_id' => User::factory()->create()->id]);
    $root = Person::ofPage($page);
    $mother = relativeOn($page, ['gender' => 'female']);
    $father = relativeOn($page);
    $other = relativeOn($page);
    $private = relativeOn($page, ['is_living' => true]);
    foreach ([[$other, $mother], [$mother, $root], [$father, $root], [$root, $private]] as [$from, $to]) {
        linkUp(LinkType::ParentOf, $from, $to);
    }

    foreach (['whole', 'descendants'] as $mode) {
        get(route('memorials.family.tree', [$page, 'mode' => $mode]))->assertNotFound();
        get(route('memorials.family.tree', [$page, 'mode' => $mode, 'key' => $page->link_token]))
            ->assertOk()->assertSee('data-mode="'.$mode.'"', false)
            ->assertSee('data-viewport')->assertSee('data-minimap')
            ->assertSee('data-node="'.$other->slug.'"', false)
            ->assertSee('key='.$page->link_token)->assertDontSee($private->slug);
    }
});
