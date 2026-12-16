<?php

use App\Enums\SyncBatchStatus;
use App\Enums\SyncRejectionReason;
use App\Enums\SyncSessionStatus;
use App\Models\Installation;
use App\Models\Project;
use App\Models\Repo;
use App\Models\SyncBatch;
use App\Models\SyncRejection;
use App\Models\SyncSession;
use Illuminate\Support\Str;
use Tests\Support\FakeDevCraftInstallation as Fake;

/*
 * WI-151 R13 to R16: a rejected record is reported precisely and remembered
 * until it is resolved, and a partial sync is never reported as success.
 */

/**
 * @return array<string, mixed>
 */
function orphanRepo(?string $projectSourceId = null): array
{
    return ['project_source_id' => $projectSourceId ?? (string) Str::uuid(), 'folder_name' => 'orphan'];
}

test('an invalid record is rejected with its identity and the invalid_record reason', function () {
    $fake = Fake::registered($this);
    $id = (string) Str::uuid();
    $sessionId = $fake->startSession('Incremental')->json('data.id');

    $fake->sendBatch($sessionId, 1, 'projects', [$fake->record($id, Fake::projectData(['name' => '']), revision: 1)])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('name')
        ->assertJsonPath('entity_type', 'projects')
        ->assertJsonPath('source_id', $id)
        ->assertJsonPath('reason', 'invalid_record')
        ->assertJsonMissingPath('parent');
});

test('a record with a missing parent names the parent and no class', function () {
    $fake = Fake::registered($this);
    $repoId = (string) Str::uuid();
    $projectId = (string) Str::uuid();
    $sessionId = $fake->startSession('Incremental')->json('data.id');

    $response = $fake->sendBatch($sessionId, 1, 'repos', [$fake->record($repoId, orphanRepo($projectId), revision: 1)])
        ->assertUnprocessable()
        ->assertJsonPath('source_id', $repoId)
        ->assertJsonPath('reason', 'missing_parent')
        ->assertJsonPath('parent', ['entity_type' => 'projects', 'source_id' => $projectId]);

    expect($response->getContent())->not->toContain('App\\\\');
});

test('an invalid record does not stop an unrelated batch of the same session', function () {
    $fake = Fake::registered($this);
    $sessionId = $fake->startSession('Incremental')->json('data.id');

    $fake->sendBatch($sessionId, 1, 'repos', [$fake->record((string) Str::uuid(), orphanRepo(), revision: 1)])->assertUnprocessable();
    $fake->sendBatch($sessionId, 2, 'projects', [$fake->record((string) Str::uuid(), Fake::projectData(), revision: 2)])->assertSuccessful();

    expect(Project::count())->toBe(1);
});

test('a rejection is stored once and a repeat only moves its last seen time', function () {
    $fake = Fake::registered($this);
    $repoId = (string) Str::uuid();
    $projectId = (string) Str::uuid();

    $sessionId = $fake->startSession('Incremental')->json('data.id');
    $fake->sendBatch($sessionId, 1, 'repos', [$fake->record($repoId, orphanRepo($projectId), revision: 1)])->assertUnprocessable();
    $firstSeen = SyncRejection::sole()->first_seen_at;

    $this->travel(10)->minutes();
    $fake->sendBatch($sessionId, 2, 'repos', [$fake->record($repoId, orphanRepo($projectId), revision: 1)])->assertUnprocessable();

    $rejection = SyncRejection::sole();
    expect($rejection->entity_type)->toBe('repos')
        ->and($rejection->source_id)->toBe($repoId)
        ->and($rejection->reason_code)->toBe(SyncRejectionReason::MissingParent)
        ->and($rejection->parent_entity_type)->toBe('projects')
        ->and($rejection->parent_source_id)->toBe($projectId)
        ->and($rejection->first_seen_at->equalTo($firstSeen))->toBeTrue()
        ->and($rejection->last_seen_at->gt($firstSeen))->toBeTrue()
        ->and($rejection->resolved_at)->toBeNull();
});

test('a later successful session does not resolve a rejection that was not resent', function () {
    $fake = Fake::registered($this);
    $sessionId = $fake->startSession('Incremental')->json('data.id');
    $fake->sendBatch($sessionId, 1, 'repos', [$fake->record((string) Str::uuid(), orphanRepo(), revision: 1)])->assertUnprocessable();
    $fake->finishSession($sessionId, 'Partial')->assertSuccessful();

    $fake->fullSync(['projects' => [$fake->record((string) Str::uuid(), Fake::projectData(), revision: 2)]], type: 'Incremental');

    expect(SyncRejection::open()->count())->toBe(1);
});

test('a rejection is resolved when the record is later accepted', function () {
    $fake = Fake::registered($this);
    $projectId = (string) Str::uuid();
    $repoId = (string) Str::uuid();
    $sessionId = $fake->startSession('Incremental')->json('data.id');
    $fake->sendBatch($sessionId, 1, 'repos', [$fake->record($repoId, orphanRepo($projectId), revision: 1)])->assertUnprocessable();

    $fake->sendBatch($sessionId, 2, 'projects', [$fake->record($projectId, Fake::projectData(), revision: 2)])->assertSuccessful();
    $fake->sendBatch($sessionId, 3, 'repos', [$fake->record($repoId, orphanRepo($projectId), revision: 1)])->assertSuccessful();

    expect(SyncRejection::open()->count())->toBe(0)
        ->and(SyncRejection::sole()->resolved_at)->not->toBeNull()
        ->and(Repo::sole()->source_id)->toBe($repoId);
});

test('a rejection is resolved when Manager already holds that revision', function () {
    $fake = Fake::registered($this);
    $id = (string) Str::uuid();
    $fake->fullSync(['projects' => [$fake->record($id, Fake::projectData(), revision: 5)]], type: 'Incremental');
    $sessionId = $fake->startSession('Incremental')->json('data.id');
    $fake->sendBatch($sessionId, 1, 'projects', [$fake->record($id, Fake::projectData(['name' => '']), revision: 6)])->assertUnprocessable();

    $fake->sendBatch($sessionId, 2, 'projects', [$fake->record($id, Fake::projectData(), revision: 5)])->assertSuccessful();

    expect(SyncRejection::open()->count())->toBe(0);
});

test('a rejection is resolved when the source deletes the record', function () {
    $fake = Fake::registered($this);
    $repoId = (string) Str::uuid();
    $sessionId = $fake->startSession('Incremental')->json('data.id');
    $fake->sendBatch($sessionId, 1, 'repos', [$fake->record($repoId, orphanRepo(), revision: 1)])->assertUnprocessable();

    $fake->sendBatch($sessionId, 2, 'repos', [$fake->tombstone($repoId, 2)])->assertSuccessful();

    expect(SyncRejection::open()->count())->toBe(0);
});

test('an unchanged child rejected for a missing parent is accepted once the parent arrives', function () {
    $fake = Fake::registered($this);
    $projectId = (string) Str::uuid();
    $repo = $fake->record((string) Str::uuid(), orphanRepo($projectId), revision: 1);

    $first = $fake->startSession('Incremental')->json('data.id');
    $fake->sendBatch($first, 1, 'repos', [$repo])->assertUnprocessable();
    $fake->finishSession($first, 'Partial')->assertSuccessful();

    $fake->fullSync(['projects' => [$fake->record($projectId, Fake::projectData(), revision: 2)], 'repos' => [$repo]], type: 'Incremental');

    expect(Repo::count())->toBe(1);
});

test('a batch left received by a server error is processed when sent again', function () {
    $fake = Fake::registered($this);
    $records = [$fake->record((string) Str::uuid(), Fake::projectData(), revision: 1)];
    $sessionId = $fake->startSession('Incremental')->json('data.id');
    SyncBatch::create([
        'sync_session_id' => $sessionId, 'batch_number' => 1, 'entity_type' => 'projects',
        'payload_hash' => Fake::hashRecords($records), 'record_count' => 1, 'status' => SyncBatchStatus::Received, 'received_at' => now(),
    ]);

    $fake->sendBatch($sessionId, 1, 'projects', $records)->assertSuccessful()->assertJsonPath('status', 'Processed');

    expect(Project::count())->toBe(1)
        ->and(SyncBatch::sole()->status)->toBe(SyncBatchStatus::Processed);
});

test('a partial session is not recorded as a successful sync', function () {
    $fake = Fake::registered($this);
    $before = now()->subHour()->startOfSecond();
    Installation::sole()->forceFill(['last_successful_sync_at' => $before, 'last_sync_error' => 'Earlier failure'])->save();

    $sessionId = $fake->startSession('Incremental')->json('data.id');
    $fake->finishSession($sessionId, 'Partial', errorMessage: '2 records held')->assertSuccessful();

    $installation = Installation::sole();
    expect($installation->last_successful_sync_at->equalTo($before))->toBeTrue()
        ->and($installation->last_sync_error)->toBe('Earlier failure')
        ->and($installation->last_partial_sync_at)->not->toBeNull()
        ->and($installation->last_partial_sync_message)->toBe('2 records held');
});

test('a completed session with a batch that was not processed is stored as partial', function () {
    $fake = Fake::registered($this);
    $sessionId = $fake->startSession('Incremental')->json('data.id');
    $fake->sendBatch($sessionId, 1, 'repos', [$fake->record((string) Str::uuid(), orphanRepo(), revision: 1)])->assertUnprocessable();

    $fake->finishSession($sessionId, 'Completed')->assertSuccessful()->assertJsonPath('data.status', 'Partial');

    expect(SyncSession::find($sessionId)->status)->toBe(SyncSessionStatus::Partial)
        ->and(Installation::sole()->last_successful_sync_at)->toBeNull()
        ->and(Installation::sole()->last_partial_sync_at)->not->toBeNull();
});

test('a completed session with every batch processed is still a success', function () {
    $fake = Fake::registered($this);

    $fake->fullSync(['projects' => [$fake->record((string) Str::uuid(), Fake::projectData(), revision: 1)]], type: 'Incremental');

    expect(Installation::sole()->last_successful_sync_at)->not->toBeNull()
        ->and(Installation::sole()->last_partial_sync_at)->toBeNull();
});

test('a partial sync counts as contact for connectivity', function () {
    $installation = Installation::factory()->create([
        'last_heartbeat_at' => now()->subDay(),
        'last_successful_sync_at' => now()->subDay(),
        'last_partial_sync_at' => now()->subSeconds(30),
    ]);

    expect($installation->status()->value)->toBe('Online');
});
