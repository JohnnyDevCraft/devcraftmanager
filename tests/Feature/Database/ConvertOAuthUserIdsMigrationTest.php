<?php

use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Tests\Support\OAuthIdentifierSchema;
use Tests\Support\UpgradeDatabase;

/*
 * These tests run the corrective migration against a second, test-owned
 * MySQL database built with the pre-fix schema, the shape existing
 * installations have today. MySQL only: SQLite accepts a UUID in an integer
 * column, so it cannot show the defect.
 */

const LEGACY_USER_ID = '12a4b6c8-0000-4000-8000-000000000001';

beforeEach(function () {
    UpgradeDatabase::requireMysql($this);

    $this->upgrade = UpgradeDatabase::create();
});

afterEach(function () {
    if (isset($this->upgrade)) {
        $this->upgrade->drop();
    }
});

/**
 * Insert a user and return its id.
 */
function seedUser(UpgradeDatabase $upgrade, ?string $id = null): string
{
    $id ??= (string) Str::uuid();

    $upgrade->connection()->table('users')->insert([
        'id' => $id,
        'name' => 'Upgrade User',
        'email' => "{$id}@example.test",
        'password' => 'not-a-real-hash',
        'created_at' => '2026-12-01 10:00:00',
        'updated_at' => '2026-12-01 10:00:00',
    ]);

    return $id;
}

/**
 * Insert a public authorization-code client and return its id.
 */
function seedClient(UpgradeDatabase $upgrade, mixed $ownerId = null, ?string $ownerType = null): string
{
    $id = (string) Str::uuid();

    $upgrade->connection()->table('oauth_clients')->insert([
        'id' => $id,
        'owner_type' => $ownerType,
        'owner_id' => $ownerId,
        'name' => 'DevCraft Desktop',
        'secret' => null,
        'provider' => null,
        'redirect_uris' => '["http://127.0.0.1:53682/callback"]',
        'grant_types' => '["authorization_code","refresh_token"]',
        'revoked' => false,
        'created_at' => '2026-12-01 10:00:00',
        'updated_at' => '2026-12-01 10:00:00',
    ]);

    return $id;
}

/**
 * Insert a row into one of the OAuth tables with the given user/owner id.
 */
function seedIdentifier(UpgradeDatabase $upgrade, string $table, mixed $value): void
{
    $db = $upgrade->connection();

    match ($table) {
        'oauth_auth_codes' => $db->table('oauth_auth_codes')->insert([
            'id' => Str::random(80), 'user_id' => $value, 'client_id' => seedClient($upgrade),
            'scopes' => '["sync"]', 'revoked' => false, 'expires_at' => '2026-12-31 00:00:00',
        ]),
        'oauth_access_tokens' => $db->table('oauth_access_tokens')->insert([
            'id' => Str::random(80), 'user_id' => $value, 'client_id' => seedClient($upgrade),
            'scopes' => '["sync"]', 'revoked' => false, 'expires_at' => '2026-12-31 00:00:00',
        ]),
        'oauth_device_codes' => $db->table('oauth_device_codes')->insert([
            'id' => Str::random(80), 'user_id' => $value, 'client_id' => seedClient($upgrade),
            'user_code' => Str::upper(Str::random(8)), 'scopes' => '["sync"]', 'revoked' => false,
        ]),
        'oauth_clients' => seedClient($upgrade, $value, User::class),
    };
}

/**
 * Record the ALTER TABLE statements the upgrade connection runs.
 *
 * @return ArrayObject<int, string>
 */
function recordAlters(): ArrayObject
{
    $alters = new ArrayObject;

    Event::listen(function (QueryExecuted $query) use ($alters): void {
        if ($query->connectionName === UpgradeDatabase::CONNECTION && str_starts_with(strtolower($query->sql), 'alter table')) {
            $alters[] = $query->sql;
        }
    });

    return $alters;
}

/**
 * Run the fix and return the exception it throws.
 */
function migrateFixExpectingFailure(UpgradeDatabase $upgrade): RuntimeException
{
    try {
        $upgrade->migrateFix();
    } catch (RuntimeException $exception) {
        return $exception;
    }

    throw new LogicException('The migration was expected to abort but succeeded.');
}

function usersIdCollation(UpgradeDatabase $upgrade): string
{
    return OAuthIdentifierSchema::column(UpgradeDatabase::CONNECTION, 'users', 'id')['collation'];
}

test('the upgrade database is built beside the test database without ending its transaction', function () {
    $this->upgrade->migrateToPreFixSchema();

    OAuthIdentifierSchema::assertStillInteger(UpgradeDatabase::CONNECTION);

    expect(DB::connection()->transactionLevel())->toBeGreaterThan(0);
});

test('upgrading the pre-fix schema converts the four columns and preserves every row', function () {
    $this->upgrade->migrateToPreFixSchema();
    $db = $this->upgrade->connection();

    $userId = seedUser($this->upgrade);
    $clientId = seedClient($this->upgrade);
    $db->table('oauth_clients')->where('id', $clientId)->update(['secret' => 'hashed-secret', 'revoked' => true]);
    $tokenId = Str::random(80);
    $db->table('oauth_access_tokens')->insert([
        'id' => $tokenId, 'user_id' => null, 'client_id' => $clientId, 'name' => null,
        'scopes' => '["sync"]', 'revoked' => false, 'created_at' => '2026-12-01 10:00:00',
        'updated_at' => '2026-12-01 10:00:00', 'expires_at' => '2026-12-31 00:00:00',
    ]);
    $db->table('oauth_refresh_tokens')->insert([
        'id' => Str::random(80), 'access_token_id' => $tokenId, 'revoked' => false, 'expires_at' => '2027-01-31 00:00:00',
    ]);
    $db->table('cache')->insert(['key' => 'unrelated', 'value' => 'kept', 'expiration' => 2000000000]);

    $tables = ['users', 'oauth_clients', 'oauth_access_tokens', 'oauth_refresh_tokens', 'cache'];
    $before = collect($tables)->mapWithKeys(fn (string $table) => [$table => $db->table($table)->get()->map(fn ($row) => (array) $row)->all()]);

    $alters = recordAlters();

    $this->upgrade->migrateFix();

    $after = collect($tables)->mapWithKeys(fn (string $table) => [$table => $db->table($table)->get()->map(fn ($row) => (array) $row)->all()]);

    expect($after->all())->toBe($before->all())
        ->and($db->table('users')->value('id'))->toBe($userId)
        ->and($alters)->toHaveCount(4);

    OAuthIdentifierSchema::assertMatchesUsers(UpgradeDatabase::CONNECTION);
});

test('a legacy integer in an identifier column aborts the upgrade without changing anything', function (string $table, string $column) {
    $this->upgrade->migrateToPreFixSchema();
    seedUser($this->upgrade, LEGACY_USER_ID);

    // 12 is the numeric prefix of the user's UUID: a numeric comparison would
    // wrongly match it, and MODIFY would silently turn it into the string "12".
    seedIdentifier($this->upgrade, $table, 12);

    $exception = migrateFixExpectingFailure($this->upgrade);

    expect($exception->getMessage())
        ->toContain("{$table}.{$column}")
        ->toContain('1 row')
        ->not->toContain('12')
        ->not->toContain(LEGACY_USER_ID);

    OAuthIdentifierSchema::assertStillInteger(UpgradeDatabase::CONNECTION);

    expect($this->upgrade->connection()->table($table)->whereNotNull($column)->pluck($column)->all())->toBe([12]);
})->with([
    'auth codes' => ['oauth_auth_codes', 'user_id'],
    'access tokens' => ['oauth_access_tokens', 'user_id'],
    'device codes' => ['oauth_device_codes', 'user_id'],
    'client owners' => ['oauth_clients', 'owner_id'],
]);

test('a character id that is not a user aborts the upgrade before any column changes', function () {
    $this->upgrade->migrateToPreFixSchema();
    $db = $this->upgrade->connection();
    seedUser($this->upgrade);

    // A partly converted column with the wrong collation still needs converting,
    // so its values are checked: this UUID belongs to no user.
    $db->statement('alter table oauth_access_tokens modify user_id char(36) collate utf8mb4_bin null');
    seedIdentifier($this->upgrade, 'oauth_access_tokens', (string) Str::uuid());

    $alters = recordAlters();
    $exception = migrateFixExpectingFailure($this->upgrade);

    expect($exception->getMessage())->toContain('oauth_access_tokens.user_id')->toContain('1 row')
        ->and($alters)->toHaveCount(0)
        ->and(OAuthIdentifierSchema::column(UpgradeDatabase::CONNECTION, 'oauth_auth_codes', 'user_id')['type'])->toBe('bigint unsigned');
});

test('an owner type that does not resolve to a model aborts the upgrade', function () {
    $this->upgrade->migrateToPreFixSchema();
    $db = $this->upgrade->connection();
    $userId = seedUser($this->upgrade);

    $db->statement('alter table oauth_clients modify owner_id char(36) collate utf8mb4_bin null');
    seedClient($this->upgrade, $userId, 'App\\Models\\RetiredOwner');

    $alters = recordAlters();
    $exception = migrateFixExpectingFailure($this->upgrade);

    expect($exception->getMessage())->toContain('oauth_clients.owner_id')->toContain('1 row')
        ->not->toContain($userId)
        ->and($alters)->toHaveCount(0);
});

test('an identifier column of an unexpected type aborts the upgrade and names the type', function () {
    $this->upgrade->migrateToPreFixSchema();
    $this->upgrade->connection()->statement('alter table oauth_device_codes modify user_id binary(16) null');

    $alters = recordAlters();
    $exception = migrateFixExpectingFailure($this->upgrade);

    expect($exception->getMessage())->toContain('oauth_device_codes.user_id')->toContain('binary(16)')
        ->and($alters)->toHaveCount(0)
        ->and(OAuthIdentifierSchema::column(UpgradeDatabase::CONNECTION, 'oauth_auth_codes', 'user_id')['type'])->toBe('bigint unsigned');
});

test('the upgrade can be re-run after a partial conversion and is then a no-op', function () {
    $this->upgrade->migrateToPreFixSchema();
    $db = $this->upgrade->connection();
    $userId = seedUser($this->upgrade);

    // Simulate a run that stopped after converting the first column, followed
    // by a successful sign-in that stored a real user id there.
    $collation = usersIdCollation($this->upgrade);
    $db->statement("alter table oauth_auth_codes modify user_id char(36) collate {$collation} not null");
    seedIdentifier($this->upgrade, 'oauth_auth_codes', $userId);

    $alters = recordAlters();
    $this->upgrade->migrateFix();

    expect($alters)->toHaveCount(3)
        ->and($db->table('oauth_auth_codes')->pluck('user_id')->all())->toBe([$userId]);

    OAuthIdentifierSchema::assertMatchesUsers(UpgradeDatabase::CONNECTION);

    // A second run converts nothing.
    $db->table('migrations')->where('migration', '2026_12_08_221217_convert_oauth_user_ids_to_uuid')->delete();
    $alters->exchangeArray([]);

    $this->upgrade->migrateFix();

    expect($alters)->toHaveCount(0);
});

test('rolling back refuses while an identifier column holds a value and reverts once they are empty', function () {
    $this->upgrade->migrateToPreFixSchema();
    $this->upgrade->migrateFix();
    $db = $this->upgrade->connection();
    $userId = seedUser($this->upgrade);
    seedIdentifier($this->upgrade, 'oauth_auth_codes', $userId);

    expect(fn () => $this->upgrade->rollbackFix())
        ->toThrow(RuntimeException::class, 'oauth_auth_codes.user_id: 1 row');

    expect($db->table('oauth_auth_codes')->pluck('user_id')->all())->toBe([$userId]);
    OAuthIdentifierSchema::assertMatchesUsers(UpgradeDatabase::CONNECTION);

    $db->table('oauth_auth_codes')->delete();

    $this->upgrade->rollbackFix();

    OAuthIdentifierSchema::assertStillInteger(UpgradeDatabase::CONNECTION);

    foreach (OAuthIdentifierSchema::columns() as $name => $expected) {
        expect(OAuthIdentifierSchema::column(UpgradeDatabase::CONNECTION, $expected['table'], $expected['column'])['nullable'])
            ->toBe($expected['nullable'], "{$name} nullability");
    }
});
