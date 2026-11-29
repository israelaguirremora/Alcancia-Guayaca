<?php

use App\Finance\FinanceException;
use App\Finance\Money;

it('parses valid amounts into cents', function (string $input, int $cents) {
    expect(Money::parse($input)->cents)->toBe($cents);
})->with([
    ['12.5', 1250],
    ['12,5', 1250],
    ['12.50', 1250],
    ['12', 1200],
    ['0.05', 5],
    ['0', 0],
    ['  7,25  ', 725],
    ['999999999.99', 99999999999],
]);

it('rejects invalid amounts with a domain exception', function (string $input) {
    expect(fn () => Money::parse($input))->toThrow(FinanceException::class, 'Monto inválido');
})->with([
    '12.555',
    '1,234',
    '1,234.56',
    'abc',
    '',
    '-5',
    '1.2.3',
    '12.',
    '.5',
    '1 000',
    '1234567890',
]);

it('parses signed amounts', function (string $input, int $cents) {
    expect(Money::parseSigned($input)->cents)->toBe($cents);
})->with([
    ['-5', -500],
    ['-12,5', -1250],
    ['5', 500],
    [' -0.05 ', -5],
]);

it('rejects invalid signed amounts', function (string $input) {
    expect(fn () => Money::parseSigned($input))->toThrow(FinanceException::class);
})->with([
    '--5',
    '- 5',
    '+5',
    '-',
    '-1,234.56',
]);

it('formats with two decimals, comma thousands and dot decimals', function (int $cents, string $formatted) {
    expect(Money::fromCents($cents)->format())->toBe($formatted);
})->with([
    [123456, '1,234.56'],
    [5, '0.05'],
    [-150, '-1.50'],
    [100000000, '1,000,000.00'],
    [0, '0.00'],
    [99, '0.99'],
    [-5, '-0.05'],
    [100, '1.00'],
    [-123456789, '-1,234,567.89'],
]);

it('knows when it is positive or zero', function () {
    expect(Money::fromCents(1)->isPositive())->toBeTrue()
        ->and(Money::fromCents(0)->isPositive())->toBeFalse()
        ->and(Money::fromCents(-1)->isPositive())->toBeFalse()
        ->and(Money::fromCents(0)->isZero())->toBeTrue()
        ->and(Money::fromCents(1)->isZero())->toBeFalse();
});

it('never uses floats', function () {
    $property = new ReflectionProperty(Money::class, 'cents');
    expect((string) $property->getType())->toBe('int');

    expect(Money::parse('12,5')->cents)->toBeInt()
        ->and(Money::parseSigned('-0.10')->cents)->toBeInt()
        ->and(Money::fromCents(1050)->format())->toBeString();

    $source = file_get_contents((new ReflectionClass(Money::class))->getFileName());
    expect($source)
        ->not->toContain('(float)')
        ->not->toContain('floatval')
        ->not->toContain(': float')
        ->not->toContain('float $')
        ->not->toContain('number_format')
        ->not->toContain('round(')
        ->not->toContain('/ 100');
});
