<?php

use Tests\Support\TestDatabaseGuard;

it('accepts database names ending in _test', function (string $name) {
    expect(TestDatabaseGuard::isSafeDatabaseName($name))->toBeTrue();
})->with([
    'alcancia_guayaca_test',
    'other_test',
]);

it('rejects database names not ending in _test', function (string $name) {
    expect(TestDatabaseGuard::isSafeDatabaseName($name))->toBeFalse();
})->with([
    'alcancia_guayaca',
    'alcancia_guayaca_test_backup',
    'test_alcancia_guayaca',
    'alcancia_guayaca_TEST',
    ':memory:',
    '',
]);
