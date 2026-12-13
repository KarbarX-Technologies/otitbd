<?php

use App\Support\Money;

it('reads typed taka as exact paisa', function (string $typed, int $paisa) {
    expect(Money::toPaisa($typed))->toBe($paisa);
})->with([
    ['1200', 120000],
    ['1200.5', 120050],
    ['1200.50', 120050],
    ['0.07', 7],
    ['১২০০.৫০', 120050],
    ['1,200.50', 120050],
    [' 35 ', 3500],
]);

it('refuses anything that is not a plain amount', function (string $typed) {
    expect(Money::toPaisa($typed))->toBeNull();
})->with(['', 'abc', '-5', '12.345', '1e3', '12.', '.5']);

it('writes paisa as taka with two decimals', function (int $paisa, string $taka) {
    expect(Money::taka($paisa))->toBe($taka);
})->with([
    [0, '0.00'],
    [7, '0.07'],
    [120050, '1,200.50'],
    [-250, '-2.50'],
]);
