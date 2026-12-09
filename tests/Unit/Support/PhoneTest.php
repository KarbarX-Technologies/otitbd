<?php

use App\Support\Phone;

it('reads a Bangladesh mobile number in any common form', function (string $typed) {
    expect(Phone::toE164($typed))->toBe('+8801712345678');
})->with([
    '01712345678',
    '+8801712345678',
    '8801712345678',
    '008801712345678',
    '01712-345678',
    '+880 1712 345 678',
    '০১৭১২৩৪৫৬৭৮',
    '1712345678',
]);

it('refuses what is not a Bangladesh mobile number', function (string $typed) {
    expect(Phone::toE164($typed))->toBeNull();
})->with([
    '',
    '0171234567',
    '017123456789',
    '01212345678',
    '02712345678',
    '+911712345678',
    'abcdefghijk',
]);

it('shows a stored number the way people write it', function () {
    expect(Phone::local('+8801712345678'))->toBe('01712345678');
});
