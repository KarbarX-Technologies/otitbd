<?php

use App\Models\District;
use App\Models\Memorial;

use function Pest\Laravel\get;
use function Pest\Laravel\withSession;

it('counts only the pages anyone may find, never family, link or unconsented living pages', function () {
    $district = District::factory()->create();
    $in = ['district_id' => $district->id];
    Memorial::factory()->count(2)->create($in);
    Memorial::factory()->living(consented: true)->create($in);
    Memorial::factory()->familyOnly()->create($in);
    Memorial::factory()->linkOnly()->create($in);
    Memorial::factory()->living()->create($in);

    get(route('districts.index'))->assertOk()
        ->assertViewHas('counts', fn ($counts): bool => $counts[$district->id] === 3)
        ->assertSeeText('৩টি স্মৃতিঘর');
});

it('lists a district with no pages yet, without a count, linked to its search', function () {
    $district = District::factory()->create(['name_bn' => 'নতুন জেলা', 'division' => 'Sylhet']);

    get(route('districts.index'))->assertOk()
        ->assertSeeText('সিলেট বিভাগ')
        ->assertSeeText('নতুন জেলা')
        ->assertSee(route('search', ['district' => $district->id]), false)
        ->assertDontSeeText('টি স্মৃতিঘর');
});

it('shows English names and counts in English', function () {
    $district = District::factory()->create(['name_en' => 'Newtown', 'division' => 'Khulna']);
    Memorial::factory()->create(['district_id' => $district->id]);

    withSession(['locale' => 'en'])->get(route('districts.index'))->assertOk()
        ->assertSeeText('Khulna Division')
        ->assertSeeText('Newtown')
        ->assertSeeText('1 memorial page');
});
