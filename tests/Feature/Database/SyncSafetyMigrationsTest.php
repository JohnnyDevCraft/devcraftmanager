<?php

use App\Enums\TombstoneOrigin;
use App\Models\Feature;
use App\Models\FeatureDoc;
use App\Models\FeatureLog;
use App\Models\Installation;
use App\Models\Project;
use App\Models\Repo;
use App\Models\RepoGroup;
use App\Models\SyncCursor;
use App\Models\SyncEpoch;
use App\Models\SyncTombstone;
use App\Models\WorkItem;
use App\Models\WorkItemProject;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Support\MigrationSandbox;

/*
 * WI-151 schema changes. The backfills are tested by calling each
 * migration's backfill on the default connection (DML only, safe inside the
 * RefreshDatabase transaction on both drivers). Up/down round trips run in a
 * separate sandbox database, because DDL must not run on the default
 * connection under MySQL.
 */

const FIRST_WI151_MIGRATION = '2026_12_14_173257_create_sync_session_records_table.php';

function wi151Migration(string $suffix): object
{
    $matches = glob(database_path("migrations/*_{$suffix}.php")) ?: [];

    return require $matches[0];
}

/**
 * @return array<string, class-string>
 */
function synchronizedModels(): array
{
    return [
        'projects' => Project::class,
        'repo_groups' => RepoGroup::class,
        'repos' => Repo::class,
        'work_items' => WorkItem::class,
        'work_item_projects' => WorkItemProject::class,
        'features' => Feature::class,
        'feature_docs' => FeatureDoc::class,
        'feature_logs' => FeatureLog::class,
    ];
}

test('the source epoch backfill copies each cursor epoch onto every synchronized row', function () {
    $installation = Installation::factory()->create();
    $epoch = (string) Str::uuid();

    $feature = Feature::factory()->for($installation)->create();
    FeatureDoc::factory()->for($installation)->for($feature)->create();
    FeatureLog::factory()->for($installation)->for($feature)->create();
    WorkItemProject::factory()->for($installation)->create();
    Repo::factory()->for($installation)->create();
    RepoGroup::factory()->for($installation)->create();

    // Nested factories create their own installations; give each one cursors.
    foreach (Installation::query()->pluck('id') as $installationId) {
        foreach (array_keys(synchronizedModels()) as $entityType) {
            SyncCursor::create(['installation_id' => $installationId, 'entity_type' => $entityType, 'source_epoch' => $epoch]);
        }
    }

    foreach (array_keys(synchronizedModels()) as $entityType) {
        DB::table($entityType)->update(['source_epoch' => null]);
    }

    wi151Migration('add_source_epoch_to_synchronized_tables')->backfill();

    foreach (array_keys(synchronizedModels()) as $entityType) {
        $epochs = DB::table($entityType)->pluck('source_epoch')->unique()->values();

        expect($epochs->all())->toBe([$epoch], "{$entityType} was not backfilled");
    }
});

test('the source epoch backfill leaves rows without a cursor unset', function () {
    $project = Project::factory()->create(['source_epoch' => null]);

    wi151Migration('add_source_epoch_to_synchronized_tables')->backfill();

    expect($project->fresh()->source_epoch)->toBeNull();
});

test('the epoch ledger backfill adopts the only cursor epoch', function () {
    $installation = Installation::factory()->create();
    $epoch = (string) Str::uuid();

    SyncCursor::create(['installation_id' => $installation->id, 'entity_type' => 'projects', 'source_epoch' => $epoch]);
    SyncCursor::create(['installation_id' => $installation->id, 'entity_type' => 'features', 'source_epoch' => $epoch]);

    wi151Migration('create_sync_epochs_table')->backfill();

    $ledger = SyncEpoch::query()->where('installation_id', $installation->id)->get();

    expect($ledger)->toHaveCount(1)
        ->and($ledger->first()->source_epoch)->toBe($epoch)
        ->and($ledger->first()->superseded_at)->toBeNull();
});

test('the epoch ledger backfill supersedes older cursor epochs', function () {
    $installation = Installation::factory()->create();
    $older = (string) Str::uuid();
    $newer = (string) Str::uuid();

    SyncCursor::create(['installation_id' => $installation->id, 'entity_type' => 'projects', 'source_epoch' => $older, 'updated_at' => now()->subDay()]);
    SyncCursor::create(['installation_id' => $installation->id, 'entity_type' => 'features', 'source_epoch' => $newer, 'updated_at' => now()]);

    wi151Migration('create_sync_epochs_table')->backfill();

    $ledger = SyncEpoch::query()->where('installation_id', $installation->id)->get()->keyBy('source_epoch');

    expect($ledger)->toHaveCount(2)
        ->and($ledger[$newer]->superseded_at)->toBeNull()
        ->and($ledger[$older]->superseded_at)->not->toBeNull();
});

test('the tombstone origin backfill marks tombstones without a source deletion time as inferred', function () {
    $installation = Installation::factory()->create();

    $inferred = SyncTombstone::create([
        'installation_id' => $installation->id, 'entity_type' => 'projects', 'source_id' => (string) Str::uuid(),
        'source_epoch' => (string) Str::uuid(), 'source_revision' => 3, 'source_deleted_at' => null, 'received_at' => now(),
    ]);
    $source = SyncTombstone::create([
        'installation_id' => $installation->id, 'entity_type' => 'projects', 'source_id' => (string) Str::uuid(),
        'source_epoch' => (string) Str::uuid(), 'source_revision' => 4, 'source_deleted_at' => now(), 'received_at' => now(),
    ]);

    SyncTombstone::query()->update(['origin' => TombstoneOrigin::Source->value]);

    wi151Migration('add_origin_to_sync_tombstones_table')->backfill();

    expect($inferred->fresh()->origin)->toBe(TombstoneOrigin::Inferred)
        ->and($source->fresh()->origin)->toBe(TombstoneOrigin::Source);
});

describe('migration round trips', function () {
    beforeEach(function () {
        $this->sandbox = MigrationSandbox::create();
        $this->sandbox->migrateBefore(FIRST_WI151_MIGRATION);
        $this->ids = seedPreFeatureRows($this->sandbox);
    });

    afterEach(function () {
        $this->sandbox?->drop();
    });

    test('a local-only project survives a rollback of the nullable remote url', function () {
        $db = $this->sandbox->connection();
        $this->sandbox->migrateFrom(FIRST_WI151_MIGRATION);

        $db->table('projects')->insert(projectRow($this->ids['installation'], remoteRepoUrl: null));

        $this->sandbox->rollbackFrom(FIRST_WI151_MIGRATION);

        $schema = Schema::connection($db->getName());
        $uniqueColumns = collect($schema->getIndexes('projects'))->where('unique', true)->pluck('columns');
        $foreignColumns = collect($schema->getForeignKeys('projects'))->pluck('columns');

        expect($db->table('projects')->count())->toBe(2)
            ->and($db->table('projects')->whereNull('remote_repo_url')->count())->toBe(0)
            ->and($db->table('projects')->where('remote_repo_url', '')->count())->toBe(1)
            ->and($uniqueColumns)->toContain(['installation_id', 'source_id'])
            ->and($foreignColumns)->toContain(['installation_id']);
    });

    test('the new migrations remove no rows when run up, down and up again', function () {
        $db = $this->sandbox->connection();
        $tables = ['users', 'installations', 'projects', 'sync_cursors', 'sync_sessions', 'sync_tombstones'];
        $counts = fn (): array => collect($tables)->mapWithKeys(fn (string $table): array => [$table => $db->table($table)->count()])->all();

        $before = $counts();

        $this->sandbox->migrateFrom(FIRST_WI151_MIGRATION);
        $this->sandbox->rollbackFrom(FIRST_WI151_MIGRATION);
        $this->sandbox->migrateFrom(FIRST_WI151_MIGRATION);

        expect($counts())->toBe($before)
            ->and($db->table('projects')->value('source_epoch'))->toBe($this->ids['epoch'])
            ->and($db->table('sync_tombstones')->value('origin'))->toBe('inferred')
            ->and($db->table('sync_epochs')->value('source_epoch'))->toBe($this->ids['epoch']);
    });
});

/**
 * Seed one row per pre-feature table on the sandbox connection.
 *
 * @return array{installation: string, epoch: string}
 */
function seedPreFeatureRows(MigrationSandbox $sandbox): array
{
    $db = $sandbox->connection();
    $userId = (string) Str::uuid();
    $installationId = (string) Str::uuid();
    $epoch = (string) Str::uuid();
    $now = '2026-12-01 10:00:00';

    $db->table('users')->insert([
        'id' => $userId, 'name' => 'Sandbox User', 'email' => "{$userId}@example.test",
        'password' => 'not-a-real-hash', 'created_at' => $now, 'updated_at' => $now,
    ]);
    $db->table('installations')->insert([
        'id' => $installationId, 'owner_user_id' => $userId, 'installation_key' => (string) Str::uuid(),
        'name' => 'Sandbox', 'hostname' => 'sandbox.local', 'registered_at' => $now, 'created_at' => $now, 'updated_at' => $now,
    ]);
    $db->table('projects')->insert(projectRow($installationId, 'https://github.com/example/demo.git'));
    $db->table('sync_cursors')->insert([
        'id' => (string) Str::uuid(), 'installation_id' => $installationId, 'entity_type' => 'projects',
        'source_epoch' => $epoch, 'last_applied_revision' => 1, 'created_at' => $now, 'updated_at' => $now,
    ]);
    $db->table('sync_sessions')->insert([
        'id' => (string) Str::uuid(), 'installation_id' => $installationId, 'client_request_id' => (string) Str::uuid(),
        'sync_type' => 'Full', 'status' => 'Completed', 'source_epoch' => $epoch, 'started_at' => $now,
        'created_at' => $now, 'updated_at' => $now,
    ]);
    $db->table('sync_tombstones')->insert([
        'id' => (string) Str::uuid(), 'installation_id' => $installationId, 'entity_type' => 'projects',
        'source_id' => (string) Str::uuid(), 'source_epoch' => $epoch, 'source_revision' => 1,
        'source_deleted_at' => null, 'received_at' => $now,
    ]);

    return ['installation' => $installationId, 'epoch' => $epoch];
}

/**
 * @return array<string, mixed>
 */
function projectRow(string $installationId, ?string $remoteRepoUrl): array
{
    $now = '2026-12-01 10:00:00';

    return [
        'id' => (string) Str::uuid(), 'installation_id' => $installationId, 'source_id' => (string) Str::uuid(),
        'source_revision' => 1, 'synced_at' => $now, 'name' => 'Sandbox project',
        'remote_repo_url' => $remoteRepoUrl, 'architecture' => '', 'created_at' => $now, 'updated_at' => $now,
    ];
}
