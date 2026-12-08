<?php

namespace Tests\Support;

use RuntimeException;

/**
 * Refuses to let the test suite touch a database that may hold real data.
 *
 * RefreshDatabase runs migrate:fresh, and the OAuth upgrade tests create and
 * drop databases, so pointing a MySQL test run at the development database
 * would wipe it.
 */
final class TestDatabaseGuard
{
    /**
     * Databases the test suite must never use.
     *
     * @var list<string>
     */
    public const PROTECTED_DATABASES = ['devcraftmanager'];

    /**
     * Throw when a MySQL connection targets a protected database.
     */
    public static function assertSafe(string $driver, ?string $database): void
    {
        if ($driver !== 'mysql') {
            return;
        }

        if (in_array(strtolower((string) $database), self::PROTECTED_DATABASES, true)) {
            throw new RuntimeException(
                "Refusing to run tests against the [{$database}] database: it may hold real data. Point DB_DATABASE at a disposable test database."
            );
        }
    }
}
