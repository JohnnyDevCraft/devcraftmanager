<?php

namespace Tests\Support;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

/**
 * A second, test-owned MySQL database for exercising migrations against an
 * existing (pre-fix) schema.
 *
 * MySQL DDL commits implicitly, so it must never run on the default test
 * connection, which RefreshDatabase wraps in a transaction. This helper runs
 * CREATE and DROP DATABASE on its own admin connection and migrates the
 * upgrade database on its own connection.
 *
 * Never point it at a database that holds real data: it drops the database
 * it creates. The name is derived from the test database and checked against
 * TestDatabaseGuard.
 */
final class UpgradeDatabase
{
    public const CONNECTION = 'mysql_upgrade';

    private const ADMIN_CONNECTION = 'mysql_upgrade_admin';

    private const FIX_MIGRATION = '2026_12_08_221217_convert_oauth_user_ids_to_uuid.php';

    public function __construct(public readonly string $database) {}

    /**
     * Skip the test unless the default connection is MySQL. When the run
     * declares DB_EXPECT_DRIVER=mysql (CI), fail instead of skipping.
     */
    public static function requireMysql(TestCase $test): void
    {
        $driver = DB::connection()->getDriverName();

        if ($driver === 'mysql') {
            return;
        }

        if (env('DB_EXPECT_DRIVER') === 'mysql') {
            $test->fail("DB_EXPECT_DRIVER is mysql but the default connection uses [{$driver}].");
        }

        $test->markTestSkipped('Requires the MySQL driver.');
    }

    /**
     * Create an empty upgrade database next to the test database.
     */
    public static function create(): self
    {
        $default = Config::get('database.connections.'.Config::get('database.default'));
        $database = $default['database'].'_upgrade';

        TestDatabaseGuard::assertSafe('mysql', $database);
        TestDatabaseGuard::assertSafe('mysql', $default['database']);

        Config::set('database.connections.'.self::ADMIN_CONNECTION, $default);
        Config::set('database.connections.'.self::CONNECTION, [...$default, 'database' => $database]);

        $instance = new self($database);
        $instance->admin()->statement("DROP DATABASE IF EXISTS `{$database}`");
        $instance->admin()->statement("CREATE DATABASE `{$database}`");

        return $instance;
    }

    /**
     * Run every migration that precedes the fix, producing the schema an
     * existing installation has today.
     */
    public function migrateToPreFixSchema(): void
    {
        $this->migrate($this->preFixMigrationPaths());
    }

    /**
     * Run the corrective migration on the upgrade database.
     */
    public function migrateFix(): void
    {
        $this->migrate([database_path('migrations/'.self::FIX_MIGRATION)]);
    }

    /**
     * Roll back the corrective migration on the upgrade database.
     */
    public function rollbackFix(): void
    {
        $exitCode = Artisan::call('migrate:rollback', [
            '--database' => self::CONNECTION,
            '--path' => [database_path('migrations/'.self::FIX_MIGRATION)],
            '--realpath' => true,
            '--force' => true,
        ]);

        if ($exitCode !== 0) {
            throw new RuntimeException('Rollback failed: '.Artisan::output());
        }
    }

    /**
     * Drop the upgrade database and forget both helper connections.
     */
    public function drop(): void
    {
        DB::purge(self::CONNECTION);
        $this->admin()->statement("DROP DATABASE IF EXISTS `{$this->database}`");
        DB::purge(self::ADMIN_CONNECTION);
    }

    public function connection(): Connection
    {
        return DB::connection(self::CONNECTION);
    }

    /**
     * @param  list<string>  $paths
     */
    private function migrate(array $paths): void
    {
        $exitCode = Artisan::call('migrate', [
            '--database' => self::CONNECTION,
            '--path' => $paths,
            '--realpath' => true,
            '--force' => true,
        ]);

        if ($exitCode !== 0) {
            throw new RuntimeException('Migration failed: '.Artisan::output());
        }
    }

    /**
     * @return list<string>
     */
    private function preFixMigrationPaths(): array
    {
        $paths = glob(database_path('migrations/*.php')) ?: [];
        sort($paths);

        return array_values(array_filter(
            $paths,
            fn (string $path): bool => strcmp(basename($path), self::FIX_MIGRATION) < 0,
        ));
    }

    private function admin(): Connection
    {
        return DB::connection(self::ADMIN_CONNECTION);
    }
}
