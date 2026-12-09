<?php

use App\Models\District;
use App\Models\Union;
use App\Models\Upazila;
use Database\Seeders\AreaSeeder;

use function Pest\Laravel\seed;

it('loads every district, upazila and union once, even when run twice', function () {
    seed(AreaSeeder::class);
    seed(AreaSeeder::class);

    expect(District::count())->toBe(64)
        ->and(Upazila::count())->toBe(562)
        ->and(Union::count())->toBe(4539);

    $cumilla = District::where('slug', 'cumilla')->sole();

    expect($cumilla->name_bn)->toBe('কুমিল্লা')
        ->and($cumilla->upazilas()->where('name_en', 'Debidwar')->value('name_bn'))->toBe('দেবিদ্বার');
});

it('adds the 2026 upazilas and moves their unions out of the parent', function () {
    seed(AreaSeeder::class);
    seed(AreaSeeder::class);

    $muradnagar = Upazila::where('slug', 'muradnagar')->sole();
    $bangra = Upazila::where('slug', 'bangra')->sole();

    expect($bangra->name_bn)->toBe('বাঙ্গরা')
        ->and($bangra->district_id)->toBe($muradnagar->district_id)
        ->and($bangra->unions()->count())->toBe(10)
        ->and($bangra->lat !== null)->toBeTrue()
        ->and($muradnagar->unions()->count())->toBe(12)
        ->and($muradnagar->unions()->where('name_bn', 'টনকী')->exists())->toBeFalse()
        ->and(Upazila::where('slug', 'chandraganj')->sole()->unions()->where('name_bn', 'মান্দারী')->exists())->toBeTrue();
});
