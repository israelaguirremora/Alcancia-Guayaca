<?php

namespace Tests\Support;

/**
 * Protects the development database from test runs: tests may only connect
 * to databases whose name ends with "_test".
 */
final class TestDatabaseGuard
{
    public const SUFFIX = '_test';

    public static function isSafeDatabaseName(string $database): bool
    {
        return str_ends_with($database, self::SUFFIX);
    }
}
