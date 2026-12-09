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
        ->and(Upazila::count())->toBe(557)
        ->and(Union::count())->toBe(4537);

    $cumilla = District::where('slug', 'cumilla')->sole();

    expect($cumilla->name_bn)->toBe('কুমিল্লা')
        ->and($cumilla->upazilas()->where('name_en', 'Debidwar')->value('name_bn'))->toBe('দেবিদ্বার');
});
