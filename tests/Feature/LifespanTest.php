<?php

use App\Enums\DatePrecision;
use App\Models\Memorial;

use function Pest\Laravel\get;

/** @return array{years: int, approx: bool}|null */
function lived(?string $born, ?DatePrecision $bornPrecision, ?string $died, ?DatePrecision $diedPrecision): ?array
{
    return (new Memorial([
        'birth_date' => $born,
        'birth_precision' => $bornPrecision,
        'death_date' => $died,
        'death_precision' => $diedPrecision,
    ]))->lifespan();
}

it('counts exact years when both days are known', function () {
    expect(lived('1925-11-27', DatePrecision::Day, '1971-12-14', DatePrecision::Day))->toBe(['years' => 46, 'approx' => false])
        ->and(lived('1925-12-20', DatePrecision::Day, '1971-12-14', DatePrecision::Day))->toBe(['years' => 45, 'approx' => false]);
});

it('marks the years approximate when a date is only a year', function () {
    expect(lived('1899-01-01', DatePrecision::Year, '1976-08-29', DatePrecision::Day))->toBe(['years' => 77, 'approx' => true])
        ->and(lived('1880-01-01', DatePrecision::About, '1932-01-01', DatePrecision::Year))->toBe(['years' => 52, 'approx' => true]);
});

it('gives nothing without both dates', function () {
    expect(lived(null, null, '1971-12-14', DatePrecision::Day))->toBeNull()
        ->and(lived('1925-11-27', DatePrecision::Day, null, null))->toBeNull();
});

it('shows the age on the memorial page and in cards', function () {
    $memorial = Memorial::factory()->create([
        'visibility' => 'public',
        'birth_date' => '1925-11-27', 'birth_precision' => DatePrecision::Day,
        'death_date' => '1971-12-14', 'death_precision' => DatePrecision::Day,
    ]);

    get(route('memorials.show', $memorial))->assertOk()->assertSee('৪৬ বছর বয়সে প্রয়াত');
    expect($memorial->card()['age'])->toBe('46 বছর');
});
