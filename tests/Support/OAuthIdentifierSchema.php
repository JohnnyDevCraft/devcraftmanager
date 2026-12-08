<?php

namespace Tests\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The OAuth columns that hold a user (or polymorphic owner) id, and the
 * assertions that prove they match the UUID users primary key.
 */
final class OAuthIdentifierSchema
{
    /**
     * @return array<string, array{table: string, column: string, nullable: bool, index: string, indexColumns: list<string>}>
     */
    public static function columns(): array
    {
        return [
            'oauth_auth_codes.user_id' => [
                'table' => 'oauth_auth_codes',
                'column' => 'user_id',
                'nullable' => false,
                'index' => 'oauth_auth_codes_user_id_index',
                'indexColumns' => ['user_id'],
            ],
            'oauth_access_tokens.user_id' => [
                'table' => 'oauth_access_tokens',
                'column' => 'user_id',
                'nullable' => true,
                'index' => 'oauth_access_tokens_user_id_index',
                'indexColumns' => ['user_id'],
            ],
            'oauth_device_codes.user_id' => [
                'table' => 'oauth_device_codes',
                'column' => 'user_id',
                'nullable' => true,
                'index' => 'oauth_device_codes_user_id_index',
                'indexColumns' => ['user_id'],
            ],
            'oauth_clients.owner_id' => [
                'table' => 'oauth_clients',
                'column' => 'owner_id',
                'nullable' => true,
                'index' => 'oauth_clients_owner_type_owner_id_index',
                'indexColumns' => ['owner_type', 'owner_id'],
            ],
        ];
    }

    /**
     * Read a column's schema metadata.
     *
     * @return array{type: string, type_name: string, collation: ?string, nullable: bool}
     */
    public static function column(?string $connection, string $table, string $column): array
    {
        $found = collect(Schema::connection($connection)->getColumns($table))->firstWhere('name', $column);

        expect($found)->not->toBeNull("{$table}.{$column} does not exist.");

        return $found;
    }

    /**
     * Assert every OAuth identifier column matches users.id in type and
     * collation (MySQL: also character set), keeps its nullability and index,
     * and carries no foreign key.
     */
    public static function assertMatchesUsers(?string $connection = null): void
    {
        $users = self::column($connection, 'users', 'id');

        foreach (self::columns() as $name => $expected) {
            $actual = self::column($connection, $expected['table'], $expected['column']);

            expect($actual['type'])->toBe($users['type'], "{$name} type")
                ->and($actual['collation'])->toBe($users['collation'], "{$name} collation")
                ->and($actual['nullable'])->toBe($expected['nullable'], "{$name} nullability");

            $index = collect(Schema::connection($connection)->getIndexes($expected['table']))
                ->firstWhere('name', $expected['index']);

            expect($index)->not->toBeNull("{$name} index {$expected['index']} is missing")
                ->and($index['columns'])->toBe($expected['indexColumns']);

            $foreignKeys = collect(Schema::connection($connection)->getForeignKeys($expected['table']))
                ->filter(fn (array $key): bool => in_array($expected['column'], $key['columns'], true));

            expect($foreignKeys)->toBeEmpty("{$name} must not carry a foreign key");

            if (DB::connection($connection)->getDriverName() === 'mysql') {
                expect(self::characterSet($connection, $expected['table'], $expected['column']))
                    ->toBe(self::characterSet($connection, 'users', 'id'), "{$name} character set");
            }
        }
    }

    /**
     * Assert every OAuth identifier column still has its pre-fix integer type.
     */
    public static function assertStillInteger(string $connection): void
    {
        foreach (self::columns() as $name => $expected) {
            expect(self::column($connection, $expected['table'], $expected['column'])['type'])
                ->toBe('bigint unsigned', "{$name} type");
        }
    }

    private static function characterSet(?string $connection, string $table, string $column): ?string
    {
        $db = DB::connection($connection);

        return $db->selectOne(
            'select character_set_name as charset from information_schema.columns where table_schema = ? and table_name = ? and column_name = ?',
            [$db->getDatabaseName(), $table, $column],
        )?->charset;
    }
}
