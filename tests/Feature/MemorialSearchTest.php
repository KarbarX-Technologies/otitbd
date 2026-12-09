<?php

use App\Models\District;
use App\Models\Memorial;
use App\Models\Union;
use App\Models\Upazila;
use App\Support\Search\MemorialSearch;

use function Pest\Laravel\travelTo;

beforeEach(fn () => travelTo('2026-12-09 12:00:00'));

/**
 * The names of the pages a search finds.
 *
 * @return list<string>
 */
function found(string $text, ?int $district = null, ?int $upazila = null, ?int $union = null, string $village = ''): array
{
    return app(MemorialSearch::class)->query($text, $district, $upazila, $union, $village)->pluck('name_en')->all();
}

describe('privacy', function () {
    it('finds only public pages', function () {
        Memorial::factory()->create(['name_bn' => 'করিম উদ্দিন', 'name_en' => 'Karim Public']);
        Memorial::factory()->familyOnly()->create(['name_bn' => 'করিম মিয়া', 'name_en' => 'Karim Family']);
        Memorial::factory()->linkOnly()->create(['name_bn' => 'করিম শেখ', 'name_en' => 'Karim Link']);

        expect(found('karim'))->toBe(['Karim Public']);
    });

    it('never finds a living person without their consent', function () {
        Memorial::factory()->living()->create(['name_bn' => 'করিম', 'name_en' => 'Karim Living']);
        Memorial::factory()->living(consented: true)->create(['name_bn' => 'করিম', 'name_en' => 'Karim Consented']);

        expect(found('karim'))->toBe(['Karim Consented'])
            ->and(Memorial::query()->publiclyListed()->pluck('name_en')->all())->toBe(['Karim Consented']);
    });

    it('does not find a living person by village or area alone', function () {
        $district = District::factory()->create();
        Memorial::factory()->living()->create(['district_id' => $district->id, 'village' => 'স্বর্ণঘোষ']);

        expect(found('', district: $district->id))->toBe([])
            ->and(found('', village: 'shornoghosh'))->toBe([]);
    });

    it('never puts the secret link in what a page shows', function () {
        expect(Memorial::factory()->create()->toArray())->not->toHaveKey('link_token');
    });
});

it('finds a name typed in Bangla, English or Banglish', function (string $typed) {
    Memorial::factory()->create(['name_bn' => 'মোহাম্মদ করিম উদ্দিন', 'name_en' => 'Mohammad Karim Uddin']);
    Memorial::factory()->create(['name_bn' => 'রহিমা খাতুন', 'name_en' => 'Rahima Khatun']);

    expect(found($typed))->toBe(['Mohammad Karim Uddin']);
})->with(['করিম', 'karim', 'korim', 'কর', 'mohammad korim', 'Uddin']);

it('reads when someone died', function () {
    Memorial::factory()->create(['name_en' => 'Died 1947', 'death_date' => '1947-05-02']);
    Memorial::factory()->create(['name_en' => 'Died 1962', 'death_date' => '1962-05-02']);
    Memorial::factory()->diedAbout(1958)->create(['name_en' => 'Died about 1958']);

    expect(found('died around 1950'))->toBe(['Died 1947'])
        ->and(found('died in 1955'))->toBe(['Died about 1958'])
        ->and(found('মৃত্যু ১৯৬২'))->toBe(['Died 1962', 'Died about 1958'])
        ->and(found('মৃত্যু ১৯৬৩'))->toBe(['Died about 1958']);
});

it('counts years back from today', function () {
    Memorial::factory()->create(['name_en' => 'Died 2006', 'death_date' => '2006-08-01']);
    Memorial::factory()->create(['name_en' => 'Died 2015', 'death_date' => '2015-08-01']);

    expect(found('প্রায় ২০ বছর আগে মারা গেছেন'))->toBe(['Died 2006'])
        ->and(found('died 20 years ago'))->toBe(['Died 2006']);
});

it('reads an age at death and a bare year', function () {
    Memorial::factory()->create(['name_en' => 'Aged 52', 'birth_date' => '1950-01-01', 'death_date' => '2002-06-01']);
    Memorial::factory()->create(['name_en' => 'Aged 80', 'birth_date' => '1920-01-01', 'death_date' => '2000-06-01']);

    expect(found('age around 50'))->toBe(['Aged 52'])
        ->and(found('1920'))->toBe(['Aged 80'])
        ->and(found('2002'))->toBe(['Aged 52']);
});

it('matches a village roughly, by its sound', function () {
    Memorial::factory()->create(['name_en' => 'In Shornoghosh', 'village' => 'স্বর্ণঘোষ', 'birth_date' => '1950-01-01', 'death_date' => '2001-01-01']);
    Memorial::factory()->create(['name_en' => 'In Shimultoli', 'village' => 'শিমুলতলী']);

    expect(found('age around 50 on shornoghosh village'))->toBe(['In Shornoghosh'])
        ->and(found('', village: 'sornogosh'))->toBe(['In Shornoghosh'])
        ->and(found('', village: 'স্বর্ণ'))->toBe(['In Shornoghosh']);
});

it('narrows by district, upazila and union', function () {
    $union = Union::factory()->create();
    $other = Union::factory()->for($union->upazila)->create();
    $upazila = $union->upazila;
    Memorial::factory()->create(['name_en' => 'Here', 'district_id' => $upazila->district_id, 'upazila_id' => $upazila->id, 'union_id' => $union->id]);
    Memorial::factory()->create(['name_en' => 'Next door', 'district_id' => $upazila->district_id, 'upazila_id' => $upazila->id, 'union_id' => $other->id]);
    Memorial::factory()->create(['name_en' => 'Elsewhere', 'district_id' => Upazila::factory()->create()->district_id]);

    expect(found('', district: $upazila->district_id))->toEqualCanonicalizing(['Here', 'Next door'])
        ->and(found('', $upazila->district_id, $upazila->id, $union->id))->toBe(['Here']);
});

it('finds nothing when nothing is asked', function () {
    Memorial::factory()->create();

    expect(found(''))->toBe([])
        ->and(found('  , '))->toBe([]);
});
