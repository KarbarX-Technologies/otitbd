<?php

use App\Enums\LinkType;
use App\Models\Memorial;
use App\Models\Person;
use App\Support\FamilyTree;
use App\Support\TreeLayout;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\get;

beforeEach(fn () => config()->set('features.family_tree', true));

function layoutOf(Memorial $page): TreeLayout
{
    $tree = FamilyTree::open($page, null);

    return new TreeLayout($tree, $tree->root ?? throw new RuntimeException('no tree'));
}

/** Every card in its own place, and everyone drawn exactly once. */
function expectTidy(TreeLayout $layout): void
{
    $places = array_map(fn (array $card): string => $card['x'].' '.$card['y'], $layout->cards);
    expect(count(array_unique($places)))->toBe(count($places));
    foreach (collect($layout->cards)->groupBy('y') as $row) {
        $xs = $row->pluck('x')->sort()->values();
        for ($i = 1; $i < $xs->count(); $i++) {
            expect($xs[$i] - $xs[$i - 1])->toBeGreaterThanOrEqual(TreeLayout::COLUMN);
        }
        expect($xs->first())->toBeGreaterThanOrEqual(TreeLayout::COLUMN / 2)
            ->and($xs->last())->toBeLessThanOrEqual($layout->width - TreeLayout::COLUMN / 2);
    }
    $drawn = collect($layout->cards)->where('pointer', false)->map(fn (array $card): int => $card['person']->id);
    expect($drawn->duplicates()->all())->toBe([])->and($layout->count())->toBe($drawn->count());
}

it('draws one person alone', function () {
    $page = Memorial::factory()->create();
    Person::ofPage($page);

    $layout = layoutOf($page);
    expectTidy($layout);
    expect($layout->cards)->toHaveCount(1)->and($layout->branches)->toBe([])->and($layout->generations)->toBe(1);
});

it('starts from the oldest ancestor on the father\'s side', function () {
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
    $drawn = collect($layout->cards)->keyBy(fn (array $card) => $card['person']->id);
    expect($drawn->keys()->sort()->values()->all())->toBe([$root->id, $father->id, $grandfather->id, $mother->id])
        ->and($drawn[$grandfather->id]['y'])->toBe(0)
        ->and($layout->generations)->toBe(3)
        // Her own parents are one tap away.
        ->and($drawn[$mother->id]['family'])->toBeTrue()
        ->and($drawn[$father->id]['family'])->toBeFalse();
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
    $x = collect($layout->cards)->mapWithKeys(fn (array $card) => [$card['person']->id => $card['x']]);
    expect($x[$first->id])->toBeLessThan($x[$root->id])
        ->and($x[$root->id])->toBeLessThan($x[$second->id])
        ->and($x[$a->id])->toBeLessThan($x[$c->id])
        ->and($x[$c->id])->toBeLessThan($x[$b->id]);
});

it('draws married cousins once, with a card that points to them', function () {
    $page = Memorial::factory()->create();
    $root = Person::ofPage($page);
    [$one, $two, $he, $she, $child] = [relativeOn($page), relativeOn($page), relativeOn($page), relativeOn($page, ['gender' => 'female']), relativeOn($page)];
    foreach ([[$root, $one], [$root, $two], [$one, $he], [$two, $she], [$he, $child], [$she, $child]] as [$parent, $to]) {
        linkUp(LinkType::ParentOf, $parent, $to);
    }
    linkUp(LinkType::SpouseOf, $he, $she);

    $layout = layoutOf($page);
    expectTidy($layout);
    $pointers = collect($layout->cards)->where('pointer', true);
    expect($pointers)->toHaveCount(1)
        ->and($pointers->first()['person']->id)->toBe($she->id)
        ->and($layout->count())->toBe(6);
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
        ->assertSee('হাসান মাহমুদ')->assertSee('২ প্রজন্মের ২ জন')
        ->assertDontSee('কামাল')->assertDontSee($kamal->slug)->assertDontSee(__('tree.state_living'));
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
        ->and(substr_count((string) $response->getContent(), 'id="p-'))->toBe(500);
    expectTidy(layoutOf($page));
});
