<?php

use App\Enums\DatePrecision;
use App\Models\Memorial;
use App\Models\Person;
use App\Support\Age;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

use function Pest\Laravel\actingAs;

// Already the 25th in Dhaka, still the 24th in UTC.
beforeEach(fn () => Carbon::setTestNow('2026-12-24 19:00:00'));

function living(?string $born, ?DatePrecision $precision = DatePrecision::Day): Memorial
{
    return Memorial::factory()->create(['is_living' => true, 'birth_date' => $born, 'birth_precision' => $born === null ? null : $precision, 'death_date' => null, 'death_precision' => null])->refresh();
}

it('counts an exact age by the day in Dhaka', function (string $born, string $age) {
    expect(Age::of(living($born))?->text())->toBe($age);
})->with(['birthday today' => ['1992-12-25', '৩৪ বছর'], 'birthday tomorrow' => ['1992-12-26', '৩৩ বছর'], 'a baby' => ['2026-05-01', '১ বছরের কম']]);

it('says "about" when only a year is known', function () {
    expect(Age::of(living('1992-01-01', DatePrecision::Year))?->text())->toBe('আনু. ৩৪ বছর')
        ->and(Age::of(living('1992-01-01', DatePrecision::About))?->text())->toBe('আনু. ৩৪ বছর')
        ->and(Age::of(Person::factory()->living()->make(['birth_year' => 1960]))?->text())->toBe('আনু. ৬৬ বছর');

    app()->setLocale('en');
    expect(Age::of(living('1992-01-01', DatePrecision::Year))?->text())->toBe('c. 34 years');
});

it('says nothing without a birth year, or without a death year for the dead', function () {
    expect(Age::of(living(null)))->toBeNull()
        ->and(Age::of(Person::factory()->living()->make()))->toBeNull()
        ->and(Age::of(Person::factory()->make(['birth_year' => 1930])))->toBeNull()
        ->and(Age::of(Person::factory()->make(['death_year' => 2010])))->toBeNull();
});

it('stops at the death', function () {
    $page = Memorial::factory()->create(['birth_date' => '1930-06-10', 'birth_precision' => DatePrecision::Day, 'death_date' => '2010-06-09', 'death_precision' => DatePrecision::Day])->refresh();

    expect(Age::of($page)?->text())->toBe('৭৯ বছর')
        ->and(Age::of(Person::factory()->make(['birth_year' => 1928, 'birth_about' => true, 'death_year' => 2010]))?->text())->toBe('আনু. ৮২ বছর');
});

it('takes someone for an adult only when that is sure', function () {
    expect(Age::isAdult(living('2008-12-25')))->toBeTrue()
        ->and(Age::isAdult(living('2008-12-26')))->toBeFalse()
        ->and(Age::isAdult(living('2008-01-01', DatePrecision::Year)))->toBeFalse()
        ->and(Age::isAdult(living('2007-01-01', DatePrecision::Year)))->toBeTrue()
        ->and(Age::isAdult(living(null)))->toBeFalse();
});

it('shows the age or the years in the tree', function () {
    config()->set('features.family_tree', true);
    ['page' => $page, 'people' => $people] = thirtyRelatives(familyPage());
    $people['grandfather']->update(['birth_about' => true]);
    $people['g']->update(['birth_year' => null]);

    $html = (string) actingAs($page->owner)->get(route('memorials.family.tree', $page))->assertOk()
        ->assertSee('প্রয়াত · আনু. ১৯২৮ – ২০১০')->assertSee('আনু. ৯৪ বছর')->getContent();
    $row = Str::betweenFirst($html, 'title="শাখা g"', '</a>');
    expect($row)->toContain('শাখা g')
        ->and(str_contains($row, 'বছর'))->toBeFalse();
});
