<?php

use App\Enums\Audience;
use App\Enums\DatePrecision;
use App\Enums\MediaKind;
use App\Enums\MediaStatus;
use App\Models\Media;
use App\Models\Memorial;
use App\Models\Union;

use function Pest\Laravel\get;
use function Pest\Laravel\travelTo;
use function Pest\Laravel\withSession;

beforeEach(fn () => travelTo('2026-12-09 12:00:00'));

it('lists what it found, with Bengali numerals and the place', function () {
    $union = Union::factory()->create(['name_bn' => 'চন্দ্রদিঘি']);
    Memorial::factory()->create([
        'name_bn' => 'রহিমা খাতুন', 'village' => 'শিমুলতলী',
        'district_id' => $union->upazila->district_id, 'upazila_id' => $union->upazila_id, 'union_id' => $union->id,
    ]);
    Memorial::factory()->create(['name_bn' => 'রহিমা বেগম', 'birth_date' => '1950-01-01', 'birth_precision' => DatePrecision::About]);

    get(route('search', ['q' => 'rohima']))
        ->assertOk()
        ->assertSee('“rohima” নামে ২টি স্মৃতিঘর পাওয়া গেছে')
        ->assertSee('রহিমা খাতুন')
        ->assertSee('শিমুলতলী')
        ->assertSee('চন্দ্রদিঘি')
        ->assertSee('১৯৪৮ – ২০১৯')
        ->assertSee('আনু. ১৯৫০ – ২০১৯')
        ->assertDontSee('মৃত্যু ২০১৯')
        ->assertSee('<meta name="robots" content="noindex">', false);
});

it('shows the first ready public portrait in the family’s chosen order', function () {
    $page = Memorial::factory()->create();
    $later = Media::factory()->for($page)->create(['position' => 3]);
    $portrait = Media::factory()->for($page)->create(['position' => 2]);

    get(route('search', ['q' => 'rahima']))->assertOk()
        ->assertSee('src="'.$portrait->thumbUrl().'"', false)
        ->assertDontSee((string) $portrait->path)
        ->assertDontSee((string) $later->thumb_path);
});

it('keeps the placeholder when a result has no publishable photo', function () {
    $page = Memorial::factory()->create();
    $media = Media::factory()->for($page)->createMany([
        ['audience' => Audience::Family],
        ['audience' => Audience::Waiting],
        ['status' => MediaStatus::Failed],
        ['kind' => MediaKind::Video],
    ]);

    $response = get(route('search', ['q' => 'rahima']))->assertOk()
        ->assertSee($page->name)->assertSee('viewBox="0 0 80 100"', false);
    foreach ($media as $item) {
        $response->assertDontSee((string) $item->thumb_path)->assertDontSee((string) $item->path);
    }
});

it('uses the public photo when a thumbnail is unavailable', function () {
    $photo = Media::factory()->create(['thumb_path' => null]);

    get(route('search', ['q' => 'rahima']))->assertOk()->assertSee('src="'.$photo->url().'"', false);
});

it('says which year it is when only one is known', function () {
    Memorial::factory()->create(['birth_date' => null]);

    get(route('search', ['q' => 'rahima']))->assertSee('মৃত্যু ২০১৯');
});

it('never shows a family-only page, a link-only page or a living person', function () {
    Memorial::factory()->familyOnly()->create(['name_bn' => 'করিম পরিবার']);
    Memorial::factory()->linkOnly()->create(['name_bn' => 'করিম লিংক']);
    Memorial::factory()->living()->create(['name_bn' => 'করিম জীবিত']);

    get(route('search', ['q' => 'করিম']))
        ->assertOk()
        ->assertSee('এই নামে এখনো কোনো স্মৃতিঘর নেই')
        ->assertDontSee('করিম পরিবার')
        ->assertDontSee('করিম লিংক')
        ->assertDontSee('করিম জীবিত');
});

it('says nothing was found in the chosen area, and offers to search without it', function () {
    $union = Union::factory()->create();
    $district = $union->upazila->district;

    get(route('search', ['q' => 'সখিনা বিবি', 'district' => $district->id, 'upazila' => $union->upazila_id]))
        ->assertOk()
        ->assertSee('এই নামে এখনো কোনো স্মৃতিঘর নেই')
        ->assertSee($union->upazila->name_bn.', '.$district->name_bn.' এলাকায়')
        ->assertSee(e(route('search', ['q' => 'সখিনা বিবি'])), false)
        ->assertSee(route('memorials.create'));
});

it('asks what to look for when nothing was typed', function () {
    Memorial::factory()->create();

    get(route('search'))->assertOk()->assertSee('কাকে খুঁজছেন?')->assertDontSee('রহিমা খাতুন');
});

it('ignores area ids that are not numbers or do not belong together', function () {
    $union = Union::factory()->create();
    $otherUnion = Union::factory()->create();
    Memorial::factory()->create(['name_bn' => 'রহিমা খাতুন', 'district_id' => $union->upazila->district_id]);

    get(route('search', ['q' => 'rahima', 'district' => 'abc', 'union' => "1'"]))->assertOk()->assertSee('রহিমা খাতুন');
    get(route('search', ['q' => 'rahima', 'district' => $union->upazila->district_id, 'upazila' => $otherUnion->upazila_id]))
        ->assertOk()->assertSee('রহিমা খাতুন');
});

it('pages long results', function () {
    Memorial::factory()->count(21)->create();

    get(route('search', ['q' => 'rahima']))->assertOk()->assertSee('পাতা ১ / ২')->assertSee('rel="next"', false);
    get(route('search', ['q' => 'rahima', 'page' => 2]))->assertOk()->assertSee('পাতা ২ / ২')->assertSee('rel="prev"', false);
});

it('speaks English when asked', function () {
    Memorial::factory()->create(['name_bn' => 'রহিমা খাতুন', 'name_en' => 'Rahima Khatun']);

    withSession(['locale' => 'en'])->get(route('search', ['q' => 'rahima']))
        ->assertOk()
        ->assertSee('1 memorial found for “rahima”')
        ->assertSee('Rahima Khatun')
        ->assertSee('1948 – 2019');
});
