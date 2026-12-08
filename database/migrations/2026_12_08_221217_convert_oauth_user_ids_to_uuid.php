<?php

use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Convert the Passport user and owner id columns to match the UUID users
 * primary key.
 *
 * The published Passport migrations create integer columns, so MySQL rejects
 * a UUID user id (error 1265) and every OAuth sign-in fails. This migration
 * is safe on existing installations:
 *
 * - Before any DDL it checks every column that still needs converting and
 *   aborts, changing nothing, if any holds a value that is not the id of an
 *   existing user (or owner). MODIFY would otherwise silently turn a legacy
 *   integer such as 12 into the string "12".
 * - Columns already in the target shape are skipped, so a run that stopped
 *   part way (MySQL DDL is not transactional) can simply be run again.
 * - It never deletes, nulls or rewrites rows, and its messages name only the
 *   table, column and row count.
 */
return new class extends Migration
{
    /**
     * Integer column types that may hold legacy numeric ids.
     *
     * @var list<string>
     */
    private const INTEGER_TYPES = ['tinyint', 'smallint', 'mediumint', 'int', 'integer', 'bigint'];

    /**
     * Character column types whose values can be checked against user ids.
     *
     * @var list<string>
     */
    private const CHARACTER_TYPES = ['char', 'varchar'];

    private const CHUNK_SIZE = 500;

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $users = $this->usersIdColumn();
        $pending = $this->columnsNeedingConversion($users);

        $this->assertSafeToConvert($pending);

        foreach ($pending as $column) {
            $this->convert($column, $users);
        }
    }

    /**
     * Reverse the migrations.
     *
     * Refuses while any of the columns holds a value: reverting would
     * truncate UUIDs. In production migrate:rollback is blocked anyway; the
     * recovery path there is restoring a backup.
     */
    public function down(): void
    {
        $problems = [];

        foreach ($this->columnMap() as $column) {
            $count = $this->oauthConnection()->table($column['table'])->whereNotNull($column['column'])->count();

            if ($count > 0) {
                $problems[] = "{$column['table']}.{$column['column']}: {$count} row(s) hold a user id";
            }
        }

        if ($problems !== []) {
            throw new RuntimeException(
                'Cannot revert the OAuth identifier columns to integers without losing data; nothing was changed. '.implode('; ', $problems).'.'
            );
        }

        foreach ($this->columnMap() as $column) {
            Schema::connection($this->getConnection())->table($column['table'], function (Blueprint $table) use ($column): void {
                $table->unsignedBigInteger($column['column'])->nullable($column['nullable'])->change();
            });
        }
    }

    /**
     * Get the migration connection name.
     */
    public function getConnection(): ?string
    {
        return $this->connection ?? config('passport.connection');
    }

    /**
     * The OAuth columns that hold a user (or polymorphic owner) id.
     *
     * @return list<array{table: string, column: string, nullable: bool, morphType: ?string}>
     */
    private function columnMap(): array
    {
        return [
            ['table' => 'oauth_auth_codes', 'column' => 'user_id', 'nullable' => false, 'morphType' => null],
            ['table' => 'oauth_access_tokens', 'column' => 'user_id', 'nullable' => true, 'morphType' => null],
            ['table' => 'oauth_device_codes', 'column' => 'user_id', 'nullable' => true, 'morphType' => null],
            ['table' => 'oauth_clients', 'column' => 'owner_id', 'nullable' => true, 'morphType' => 'owner_type'],
        ];
    }

    /**
     * Read users.id, the shape every converted column must match.
     *
     * @return array{type: string, type_name: string, collation: ?string}
     */
    private function usersIdColumn(): array
    {
        $users = $this->findColumn(null, 'users', 'id');
        $driver = DB::connection()->getDriverName();

        $supported = match ($driver) {
            'mysql' => $users !== null && $users['type'] === 'char(36)',
            'sqlite' => $users !== null && $users['type_name'] === 'varchar',
            default => false,
        };

        if (! $supported) {
            $found = $users['type'] ?? 'missing';

            throw new RuntimeException(
                "Cannot convert the OAuth identifier columns: users.id must be a char(36) UUID on MySQL (varchar on SQLite), found [{$found}] on [{$driver}]. Nothing was changed."
            );
        }

        return $users;
    }

    /**
     * The columns whose type or collation differs from users.id.
     *
     * @param  array{type: string, type_name: string, collation: ?string}  $users
     * @return list<array{table: string, column: string, nullable: bool, morphType: ?string, current: array{type: string, type_name: string, collation: ?string, nullable: bool}}>
     */
    private function columnsNeedingConversion(array $users): array
    {
        $pending = [];

        foreach ($this->columnMap() as $column) {
            $current = $this->findColumn($this->getConnection(), $column['table'], $column['column']);

            if ($current === null) {
                throw new RuntimeException("Cannot convert {$column['table']}.{$column['column']}: the column does not exist. Nothing was changed.");
            }

            if ($current['type'] === $users['type'] && $current['collation'] === $users['collation']) {
                continue;
            }

            $pending[] = [...$column, 'current' => $current];
        }

        return $pending;
    }

    /**
     * Abort before any DDL if a column that still needs converting holds a
     * value that is not the id of an existing user (or owner).
     *
     * @param  list<array{table: string, column: string, nullable: bool, morphType: ?string, current: array{type: string, type_name: string, collation: ?string, nullable: bool}}>  $pending
     */
    private function assertSafeToConvert(array $pending): void
    {
        $problems = [];

        foreach ($pending as $column) {
            $typeName = strtolower($column['current']['type_name']);
            $name = "{$column['table']}.{$column['column']}";

            if (in_array($typeName, self::INTEGER_TYPES, true)) {
                // A UUID cannot be stored in an integer column, so any value is a
                // legacy id. Comparing it with users.id in SQL would cast the UUID
                // to a number and could falsely match (12 = '12a4...').
                $count = $this->oauthConnection()->table($column['table'])->whereNotNull($column['column'])->count();

                if ($count > 0) {
                    $problems[] = "{$name}: {$count} row(s) hold a legacy integer id";
                }

                continue;
            }

            if (! in_array($typeName, self::CHARACTER_TYPES, true)) {
                $problems[] = "{$name}: unexpected column type [{$column['current']['type']}]";

                continue;
            }

            $count = $this->countUnknownIdentifiers($column['table'], $column['column'], $column['morphType']);

            if ($count > 0) {
                $problems[] = "{$name}: {$count} row(s) hold a value that is not a known user id";
            }
        }

        if ($problems !== []) {
            throw new RuntimeException(
                'Cannot convert the OAuth identifier columns safely; nothing was changed. '.implode('; ', $problems).'. See docs/oauth-uuid-user-id-migration.md.'
            );
        }
    }

    /**
     * Count rows whose identifier does not match an existing record, comparing
     * values as strings in PHP.
     */
    private function countUnknownIdentifiers(string $table, string $column, ?string $morphType): int
    {
        $query = $this->oauthConnection()->table($table)->whereNotNull($column);

        if ($morphType === null) {
            return $this->countUnknownValues($query->pluck($column)->all(), $this->userModel());
        }

        $unknown = 0;

        foreach ($query->get([$morphType, $column])->groupBy($morphType) as $type => $rows) {
            $model = $this->resolveMorphModel((string) $type);
            $values = $rows->pluck($column)->all();

            $unknown += $model === null ? count($values) : $this->countUnknownValues($values, $model);
        }

        return $unknown;
    }

    /**
     * @param  array<int, mixed>  $values
     */
    private function countUnknownValues(array $values, Model $model): int
    {
        $values = array_map(fn (mixed $value): string => (string) $value, $values);
        $known = [];

        foreach (array_chunk(array_values(array_unique($values)), self::CHUNK_SIZE) as $chunk) {
            $found = DB::connection($model->getConnectionName())
                ->table($model->getTable())
                ->whereIn($model->getKeyName(), $chunk)
                ->pluck($model->getKeyName())
                ->map(fn (mixed $key): string => (string) $key)
                ->all();

            $known = [...$known, ...array_intersect($chunk, $found)];
        }

        $known = array_flip($known);

        return count(array_filter($values, fn (string $value): bool => ! isset($known[$value])));
    }

    /**
     * Resolve an owner_type value to a model instance, or null when it does not
     * name a model.
     */
    private function resolveMorphModel(string $type): ?Model
    {
        $class = Relation::getMorphedModel($type) ?? $type;

        if (! class_exists($class) || ! is_subclass_of($class, Model::class)) {
            return null;
        }

        return new $class;
    }

    /**
     * The model Passport stores in the user_id columns.
     */
    private function userModel(): Model
    {
        /** @var class-string<Model> $class */
        $class = config('auth.providers.users.model');

        return new $class;
    }

    /**
     * Change one column to char(36), restating its nullability and copying the
     * collation (and so the character set) of users.id. Indexes are kept.
     *
     * @param  array{table: string, column: string, nullable: bool, morphType: ?string, current: array{type: string, type_name: string, collation: ?string, nullable: bool}}  $column
     * @param  array{type: string, type_name: string, collation: ?string}  $users
     */
    private function convert(array $column, array $users): void
    {
        Schema::connection($this->getConnection())->table($column['table'], function (Blueprint $table) use ($column, $users): void {
            $definition = $table->char($column['column'], 36)->nullable($column['current']['nullable']);

            if ($users['collation'] !== null) {
                $definition->collation($users['collation']);
            }

            $definition->change();
        });
    }

    /**
     * @return array{type: string, type_name: string, collation: ?string, nullable: bool}|null
     */
    private function findColumn(?string $connection, string $table, string $column): ?array
    {
        foreach (Schema::connection($connection)->getColumns($table) as $definition) {
            if ($definition['name'] === $column) {
                return $definition;
            }
        }

        return null;
    }

    private function oauthConnection(): Connection
    {
        return DB::connection($this->getConnection());
    }
};
