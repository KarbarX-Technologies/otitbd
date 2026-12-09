<?php

use App\Support\Numerals;

it('converts western digits to Bengali digits for Bangla', function () {
    expect(Numerals::localize('১৯৪৮ – 2019', 'bn'))->toBe('১৯৪৮ – ২০১৯')
        ->and(Numerals::localize(1234567890, 'bn'))->toBe('১২৩৪৫৬৭৮৯০');
});

it('leaves digits unchanged for English', function () {
    expect(Numerals::localize('9 December 2019', 'en'))->toBe('9 December 2019');
});
