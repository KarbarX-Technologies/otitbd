<?php

use App\Models\Union;
use App\Models\Upazila;
use App\Models\UpazilaOutline;
use App\Support\Areas\NearestArea;
use Database\Seeders\AreaSeeder;

use function Pest\Laravel\seed;

/*
 * The "my area" button: a phone's position is placed in the union nearest to it, inside the
 * upazila whose border holds it. Borders: geoBoundaries ADM3 (BBS, OCHA ROAP, CC BY 3.0 IGO).
 */

it('loads a border for every upazila that has one', function () {
    seed(AreaSeeder::class);

    expect(UpazilaOutline::count())->toBe(544)
        ->and(Upazila::whereNotNull('outline_key')->count())->toBe(544);
});

it('places a point in its upazila and nearest union', function () {
    seed(AreaSeeder::class);
    $charadi = Union::where('name_bn', 'চরাদি')->sole();

    expect(app(NearestArea::class)->find(22.6093, 90.4117))->toBe([
        'district' => $charadi->upazila->district_id,
        'upazila' => $charadi->upazila_id,
        'union' => $charadi->id,
    ]);
});

it('finds a 2026 upazila that has no border of its own yet', function () {
    seed(AreaSeeder::class);
    $bangra = Upazila::where('slug', 'bangra')->sole();

    expect(app(NearestArea::class)->find(23.6733, 90.9665)['upazila'] ?? null)->toBe($bangra->id);
});

it('gives nothing for a point outside Bangladesh', function () {
    seed(AreaSeeder::class);

    expect(app(NearestArea::class)->find(0.0, 0.0))->toBeNull()
        ->and(app(NearestArea::class)->find(28.6, 77.2))->toBeNull(); // Delhi
});

it('tells inside from outside, and a hole from the shape around it', function () {
    $square = [[90.0, 23.0], [91.0, 23.0], [91.0, 24.0], [90.0, 24.0], [90.0, 23.0]];
    $hole = [[90.4, 23.4], [90.6, 23.4], [90.6, 23.6], [90.4, 23.6], [90.4, 23.4]];
    $outline = new UpazilaOutline(['polygons' => [[$square, $hole]]]);

    expect($outline->contains(23.2, 90.2))->toBeTrue()
        ->and($outline->contains(23.5, 90.5))->toBeFalse()
        ->and($outline->contains(25.0, 90.5))->toBeFalse();
});
