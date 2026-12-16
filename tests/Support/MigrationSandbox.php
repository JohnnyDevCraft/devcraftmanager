<?php

namespace Tests\Support;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * A throwaway database, separate from the default test connection, for
 * running migrations up and down against seeded data.
 *
 * DDL must never run on the default connection: RefreshDatabase wraps it in
 * a transaction, and MySQL commits DDL implicitly. On SQLite the sandbox is a
 * temporary file; on MySQL it is the test-owned upgrade database that
 * UpgradeDatabase creates and drops.
 */
final class MigrationSandbox
{
    private const SQLITE_CONNECTION = 'sqlite_migration_sandbox';

    private function __construct(
        private readonly string $connectionName,
        private readonly ?UpgradeDatabase $upgrade,
        private readonly ?string $sqlitePath,
    ) {}

    public static function create(): self
    {
        if (DB::connection()->getDriverName() === 'mysql') {
            $upgrade = UpgradeDatabase::create();

            return new self(UpgradeDatabase::CONNECTION, $upgrade, null);
        }

        $path = tempnam(sys_get_temp_dir(), 'migration-sandbox-');

        if ($path === false) {
            throw new RuntimeException('Could not create a temporary SQLite database.');
        }

        Config::set('database.connections.'.self::SQLITE_CONNECTION, [
            'driver' => 'sqlite',
            'database' => $path,
            'prefix' => '',
            'foreign_key_constraints' => true,
        ]);

        return new self(self::SQLITE_CONNECTION, null, $path);
    }

    public function connection(): Connection
    {
        return DB::connection($this->connectionName);
    }

    /**
     * Run every migration whose file name sorts before the given one.
     */
    public function migrateBefore(string $firstMigration): void
    {
        $this->run('migrate', $this->paths(fn (string $name): bool => strcmp($name, $firstMigration) < 0));
    }

    /**
     * Run the given migration and every later one, as one batch.
     */
    public function migrateFrom(string $firstMigration): void
    {
        $this->run('migrate', $this->paths(fn (string $name): bool => strcmp($name, $firstMigration) >= 0));
    }

    /**
     * Roll back the given migration and every later one.
     */
    public function rollbackFrom(string $firstMigration): void
    {
        $this->run('migrate:rollback', $this->paths(fn (string $name): bool => strcmp($name, $firstMigration) >= 0));
    }

    public function drop(): void
    {
        DB::purge($this->connectionName);

        if ($this->upgrade !== null) {
            $this->upgrade->drop();
        }

        if ($this->sqlitePath !== null && is_file($this->sqlitePath)) {
            unlink($this->sqlitePath);
        }
    }

    /**
     * @param  list<string>  $paths
     */
    private function run(string $command, array $paths): void
    {
        $exitCode = Artisan::call($command, [
            '--database' => $this->connectionName,
            '--path' => $paths,
            '--realpath' => true,
            '--force' => true,
        ]);

        if ($exitCode !== 0) {
            throw new RuntimeException("{$command} failed: ".Artisan::output());
        }
    }

    /**
     * @param  callable(string): bool  $filter
     * @return list<string>
     */
    private function paths(callable $filter): array
    {
        $paths = glob(database_path('migrations/*.php')) ?: [];
        sort($paths);

        return array_values(array_filter($paths, fn (string $path): bool => $filter(basename($path))));
    }
}
