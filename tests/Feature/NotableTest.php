<?php

use App\Enums\DatePrecision;
use App\Enums\NotableField;
use App\Livewire\Admin\MemorialForm;
use App\Livewire\Admin\NotableSectionForm;
use App\Livewire\MemorialEditor;
use App\Models\Memorial;
use App\Models\User;
use App\Support\NotableSection;
use Database\Seeders\NotablePeopleSeeder;
use Livewire\Exceptions\PublicPropertyNotFoundException;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\seed;
use function Pest\Laravel\travel;

describe('while the switch is off (the default)', function () {
    it('hides the বরেণ্য page, the home section and every notable page', function () {
        $poet = Memorial::factory()->notable()->create(['name_bn' => 'বরেণ্য কবি', 'name_en' => 'Notable Poet']);

        expect(NotableSection::enabled())->toBeFalse();
        get(route('notable.index'))->assertNotFound();
        get(route('memorials.show', $poet))->assertNotFound();
        get(route('home'))->assertOk()->assertDontSeeText('বরেণ্য কবি')->assertDontSee(route('notable.index'), false);
        get(route('search', ['q' => 'বরেণ্য']))->assertOk()->assertDontSeeText('বরেণ্য কবি');
        expect(Memorial::query()->publiclyListed()->count())->toBe(0);
    });

    it('still lists ordinary family pages', function () {
        Memorial::factory()->create(['name_bn' => 'পরিবারের মানুষ']);

        get(route('home'))->assertOk()->assertSeeText('পরিবারের মানুষ');
    });
});

describe('while the switch is on', function () {
    beforeEach(fn () => NotableSection::setEnabled(true));

    it('lists notable people by field, with their page, field and sources', function () {
        $poet = Memorial::factory()->notable(NotableField::Poet)->create(['name_bn' => 'বরেণ্য কবি']);
        Memorial::factory()->notable(NotableField::Scientist)->create(['name_bn' => 'বরেণ্য বিজ্ঞানী']);

        get(route('notable.index'))->assertOk()
            ->assertSeeInOrder(['কবি', 'বরেণ্য কবি', 'বিজ্ঞানী', 'বরেণ্য বিজ্ঞানী']);

        get(route('memorials.show', $poet))->assertOk()
            ->assertSeeText('তথ্যসূত্র')
            ->assertSee('https://bn.banglapedia.org/', false);

        get(route('home'))->assertOk()->assertSeeText('বরেণ্য কবি')->assertSee(route('notable.index'), false);
    });

    it('links a page to the others in its groups and to its relations, public pages only', function () {
        $page = Memorial::factory()->notable(NotableField::FreedomFighter)->create([
            'name_bn' => 'প্রথম বীর',
            'notable_groups' => ['bir-sreshtho'],
            'notable_links' => [['slug' => 'baba-page', 'relation' => 'father'], ['slug' => 'hidden-page', 'relation' => 'teacher']],
        ]);
        Memorial::factory()->notable(NotableField::FreedomFighter)->create(['name_bn' => 'দ্বিতীয় বীর', 'notable_groups' => ['bir-sreshtho']]);
        Memorial::factory()->notable(NotableField::FreedomFighter)->familyOnly()->create(['name_bn' => 'লুকানো বীর', 'notable_groups' => ['bir-sreshtho']]);
        Memorial::factory()->notable()->create(['slug' => 'baba-page', 'name_bn' => 'বাবার পাতা']);
        Memorial::factory()->notable()->familyOnly()->create(['slug' => 'hidden-page', 'name_bn' => 'লুকানো শিক্ষক']);

        get(route('memorials.show', $page))->assertOk()
            ->assertSeeText('সাত বীরশ্রেষ্ঠ')
            ->assertSeeText('দ্বিতীয় বীর')
            ->assertSeeText('সম্পর্ক')
            ->assertSeeText('বাবা:')
            ->assertSeeText('বাবার পাতা')
            ->assertDontSeeText('লুকানো বীর')
            ->assertDontSeeText('লুকানো শিক্ষক');
    });

    it('never lists a notable page that is not public', function (string $state) {
        Memorial::factory()->notable()->{$state}()->create(['name_bn' => 'লুকানো বরেণ্য']);

        get(route('notable.index'))->assertOk()->assertDontSeeText('লুকানো বরেণ্য');
        get(route('home'))->assertOk()->assertDontSeeText('লুকানো বরেণ্য');
    })->with(['familyOnly', 'linkOnly']);

    it('keeps notable pages out of "recently added"', function () {
        Memorial::factory()->notable()->create(['name_bn' => 'বরেণ্য কবি']);

        get(route('home'))->assertOk()->assertDontSeeText('সম্প্রতি যুক্ত স্মৃতিঘর');
    });
});

describe('the admin', function () {
    beforeEach(fn () => actingAs(User::factory()->create(['is_admin' => true])));

    it('turns the switch on and off on the settings page', function () {
        Livewire::test(NotableSectionForm::class)->assertSet('enabled', false)
            ->set('enabled', true)->call('save');
        expect(NotableSection::enabled())->toBeTrue();

        Livewire::test(NotableSectionForm::class)->set('enabled', false)->call('save');
        expect(NotableSection::enabled())->toBeFalse();
    });

    it('saves a notable page with its field and sources, and reads them back', function () {
        Livewire::test(MemorialForm::class)
            ->set('nameBn', 'বেগম রোকেয়া')
            ->set('visibility', 'public')
            ->set('notableField', 'reformer')
            ->set('sourcesText', "বাংলাপিডিয়া | https://bn.banglapedia.org/\nWikipedia | https://en.wikipedia.org/wiki/Begum_Rokeya")
            ->call('save')->assertHasNoErrors();

        $memorial = Memorial::sole();
        expect($memorial->notable_field)->toBe(NotableField::SocialReformer)
            ->and($memorial->owner_id)->toBeNull()
            ->and($memorial->sources)->toHaveCount(2)
            ->and($memorial->sources[1]['url'])->toBe('https://en.wikipedia.org/wiki/Begum_Rokeya');

        Livewire::test(MemorialForm::class, ['memorial' => $memorial])
            ->assertSet('notableField', 'reformer')
            ->assertSet('sourcesText', "বাংলাপিডিয়া | https://bn.banglapedia.org/\nWikipedia | https://en.wikipedia.org/wiki/Begum_Rokeya");
    });

    it('refuses a notable page without a source, with a bad link, or with an owner', function (string $sources, string $phone, string $error) {
        Livewire::test(MemorialForm::class)
            ->set('nameBn', 'বরেণ্য কবি')
            ->set('notableField', 'poet')
            ->set('sourcesText', $sources)
            ->set('ownerPhone', $phone)
            ->call('save')->assertHasErrors([$error]);

        expect(Memorial::count())->toBe(0);
    })->with([
        'no source' => ['', '', 'sourcesText'],
        'not a web link' => ['বই | javascript:alert(1)', '', 'sourcesText'],
        'no title' => [' | https://example.org', '', 'sourcesText'],
        'an owner' => ['বই | https://example.org', '01711000000', 'ownerPhone'],
    ]);
});

it('gives a family no way to make their page notable', function () {
    $owner = User::factory()->create();
    $memorial = Memorial::factory()->create(['owner_id' => $owner->id]);
    actingAs($owner);

    expect(fn () => Livewire::test(MemorialEditor::class, ['memorial' => $memorial])->set('notableField', 'poet'))
        ->toThrow(PublicPropertyNotFoundException::class);
});

it('refuses the switch to someone who is not an admin', function () {
    actingAs(User::factory()->create());

    Livewire::test(NotableSectionForm::class)->assertForbidden();
});

describe('the first list', function () {
    /** @return list<array{slug: string, name_en: string, field: string, district: string, born: array{0: string, 1: string}, died: array{0: string, 1: string}, story: string, sources: list<array{title: string, url: string}>, groups?: list<string>, links?: list<array{slug: string, relation: string}>}> */
    function notablePeople(): array
    {
        return require database_path('data/notable_people.php');
    }

    it('has, for every person, a known field, valid dates in order, a real district and two web sources', function () {
        $districtSlugs = array_column(require database_path('data/bd_areas.php'), 'slug');
        $slugs = [];

        foreach (notablePeople() as $person) {
            $name = $person['name_en'];
            expect(NotableField::tryFrom($person['field']))->not->toBeNull("field of $name")
                ->and(in_array($person['district'], $districtSlugs, true))->toBeTrue("district of $name")
                ->and(count($person['sources']))->toBeGreaterThanOrEqual(2, "sources of $name");

            foreach ($person['sources'] as $source) {
                expect($source['url'])->toStartWith('https://')->and($source['title'])->not->toBeEmpty();
            }

            $dates = [];
            foreach (['born', 'died'] as $event) {
                [$value, $precision] = $person[$event];
                expect(DatePrecision::tryFrom($precision))->not->toBeNull("$event precision of $name")
                    ->and($value)->toMatch($precision === 'day' ? '/^\d{4}-\d{2}-\d{2}$/' : '/^\d{4}$/');
                $dates[$event] = strlen($value) === 4 ? "$value-01-01" : $value;
            }
            expect($dates['died'] > $dates['born'])->toBeTrue("dates of $name");

            $slugs[] = $person['slug'];
        }

        expect($slugs)->toHaveCount(count(array_unique($slugs)));
    });

    it('names only known groups and relations, and writes every relation on both pages', function () {
        $people = collect(notablePeople())->keyBy('slug')->all();
        $inverse = ['father' => 'son', 'son' => 'father', 'teacher' => 'student', 'student' => 'teacher'];

        foreach ($people as $slug => $person) {
            foreach ($person['groups'] ?? [] as $group) {
                expect(trans()->has("notable.groups.$group"))->toBeTrue("group $group of $slug");
            }
            foreach ($person['links'] ?? [] as $link) {
                expect($inverse)->toHaveKey($link['relation'])
                    ->and(array_key_exists($link['slug'], $people))->toBeTrue("link from $slug");
                $back = collect($people[$link['slug']]['links'] ?? [])->firstWhere('slug', $slug);
                expect($back['relation'] ?? null)->toBe($inverse[$link['relation']], "link back from {$link['slug']} to $slug");
            }
        }
    });

    it('is loaded once, public, without an owner, and never overwrites an admin edit', function () {
        seed(NotablePeopleSeeder::class);
        $count = count(notablePeople());

        expect(Memorial::query()->whereNotNull('notable_field')->count())->toBe($count)
            ->and(Memorial::query()->whereNotNull('owner_id')->count())->toBe(0);

        travel(1)->minutes();
        Memorial::query()->where('slug', 'kazi-nazrul-islam')->first()?->update(['story' => 'অ্যাডমিনের লেখা']);
        seed(NotablePeopleSeeder::class);

        expect(Memorial::count())->toBe($count)
            ->and(Memorial::query()->where('slug', 'kazi-nazrul-islam')->value('story'))->toBe('অ্যাডমিনের লেখা');
    });

    it('brings the story of a page nobody has edited up to date, and keeps it unedited', function () {
        seed(NotablePeopleSeeder::class);
        $page = Memorial::query()->where('slug', 'munier-chowdhury')->firstOrFail();
        $page->timestamps = false;
        $page->update(['story' => 'পুরোনো লেখা']);

        travel(1)->minutes();
        seed(NotablePeopleSeeder::class);

        $page = $page->fresh();
        $seeded = collect(notablePeople())->firstWhere('slug', 'munier-chowdhury');
        expect($page?->story)->toBe($seeded['story'])
            ->and($page?->updated_at?->equalTo($page->created_at))->toBeTrue();
    });
});
