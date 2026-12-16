<?php

use App\Enums\SyncBatchStatus;
use App\Enums\SyncSessionStatus;
use App\Enums\TombstoneOrigin;
use App\Exceptions\SyncConflictException;
use App\Models\Installation;
use App\Models\Project;
use App\Models\SyncBatch;
use App\Models\SyncEpoch;
use App\Models\SyncSession;
use App\Models\SyncSessionRecord;
use App\Models\SyncTombstone;
use App\Models\WorkItem;
use App\Services\Sync\SyncService;
use Illuminate\Support\Str;
use Tests\Support\FakeDevCraftInstallation as Fake;

/*
 * WI-151 R1 to R4: a Full or Reconciliation session deletes only what it
 * provably did not receive, never by timestamp, and epochs are isolated.
 */

const SUPERSEDED_EPOCH_MESSAGE = 'This source epoch has been superseded by a newer one for this installation.';

/**
 * Seed two projects, A and B, at revision 1 and move the clock on.
 *
 * @return array{0: string, 1: string}
 */
function seedTwoProjects(Fake $fake, mixed $test): array
{
    $a = (string) Str::uuid();
    $b = (string) Str::uuid();

    $fake->fullSync(['projects' => [
        $fake->record($a, Fake::projectData(['name' => 'A']), revision: 1),
        $fake->record($b, Fake::projectData(['name' => 'B']), revision: 1),
    ]], type: 'Incremental');

    $test->travel(1)->minutes();

    return [$a, $b];
}

test('a session records every live record it receives, unchanged ones included', function () {
    $fake = Fake::registered($this);
    [$a, $b] = seedTwoProjects($fake, $this);

    $sessionId = $fake->startSession('Full')->json('data.id');
    $fake->sendBatch($sessionId, 1, 'projects', [
        $fake->record($a, Fake::projectData(['name' => 'A']), revision: 1),
        $fake->record($b, Fake::projectData(['name' => 'B']), revision: 1),
    ])->assertSuccessful()->assertJsonPath('session.records_updated', 0);

    expect(SyncSessionRecord::query()->where('sync_session_id', $sessionId)->pluck('source_id')->sort()->values()->all())
        ->toBe(collect([$a, $b])->sort()->values()->all());
});

test('an out-of-order record is skipped but still recorded', function () {
    $fake = Fake::registered($this);
    $id = (string) Str::uuid();
    $fake->fullSync(['projects' => [$fake->record($id, Fake::projectData(['name' => 'New']), revision: 5)]], type: 'Incremental');

    $sessionId = $fake->startSession('Full')->json('data.id');
    $fake->sendBatch($sessionId, 1, 'projects', [$fake->record($id, Fake::projectData(['name' => 'Old']), revision: 2)])->assertSuccessful();

    expect(Project::sole()->name)->toBe('New')
        ->and(SyncSessionRecord::query()->where('sync_session_id', $sessionId)->where('source_id', $id)->exists())->toBeTrue();
});

test('a declared-complete full session with unchanged records deletes nothing it sent', function () {
    $fake = Fake::registered($this);
    [$a, $b] = seedTwoProjects($fake, $this);

    $fake->fullSync(['projects' => [
        $fake->record($a, Fake::projectData(['name' => 'A']), revision: 1),
        $fake->record($b, Fake::projectData(['name' => 'B']), revision: 1),
    ]], coverageComplete: true);

    expect(Project::count())->toBe(2)
        ->and(SyncTombstone::count())->toBe(0);
});

test('a session reported as partial infers no deletion', function () {
    $fake = Fake::registered($this);
    [$a] = seedTwoProjects($fake, $this);

    $sessionId = $fake->startSession('Full')->json('data.id');
    $fake->sendBatch($sessionId, 1, 'projects', [$fake->record($a, Fake::projectData(['name' => 'A']), revision: 1)])->assertSuccessful();
    $fake->finishSession($sessionId, 'Partial', coverageComplete: true)->assertSuccessful();

    expect(Project::count())->toBe(2);
});

test('a completed session with a failed batch infers no deletion', function () {
    $fake = Fake::registered($this);
    [$a] = seedTwoProjects($fake, $this);

    $sessionId = $fake->startSession('Full')->json('data.id');
    $fake->sendBatch($sessionId, 1, 'projects', [$fake->record($a, Fake::projectData(['name' => 'A']), revision: 1)])->assertSuccessful();
    $fake->sendBatch($sessionId, 2, 'repos', [
        $fake->record((string) Str::uuid(), ['project_source_id' => (string) Str::uuid(), 'folder_name' => 'orphan'], revision: 1),
    ])->assertStatus(422);
    $fake->finishSession($sessionId, 'Completed', coverageComplete: true)->assertSuccessful();

    expect(Project::count())->toBe(2);
});

test('a completed session with a batch left received infers no deletion', function () {
    $fake = Fake::registered($this);
    [$a] = seedTwoProjects($fake, $this);

    $sessionId = $fake->startSession('Full')->json('data.id');
    $fake->sendBatch($sessionId, 1, 'projects', [$fake->record($a, Fake::projectData(['name' => 'A']), revision: 1)])->assertSuccessful();
    SyncBatch::create([
        'sync_session_id' => $sessionId, 'batch_number' => 2, 'entity_type' => 'projects', 'payload_hash' => str_repeat('b', 64),
        'record_count' => 1, 'status' => SyncBatchStatus::Received, 'received_at' => now(),
    ]);
    $fake->finishSession($sessionId, 'Completed', coverageComplete: true)->assertSuccessful();

    expect(Project::count())->toBe(2);
});

test('a session that fails mid-way infers no deletion', function () {
    $fake = Fake::registered($this);
    [$a] = seedTwoProjects($fake, $this);

    $sessionId = $fake->startSession('Full')->json('data.id');
    $fake->sendBatch($sessionId, 1, 'projects', [$fake->record($a, Fake::projectData(['name' => 'A']), revision: 1)])->assertSuccessful();
    $fake->finishSession($sessionId, 'Failed', coverageComplete: true, errorMessage: 'Service stopped')->assertSuccessful();

    expect(Project::count())->toBe(2);
});

test('a session without the coverage declaration infers no deletion, even with safe-full-sync configured', function () {
    config(['devcraft.desktop_client.capabilities' => ['safe-full-sync']]);
    $fake = Fake::registered($this);
    [$a] = seedTwoProjects($fake, $this);

    $fake->fullSync(['projects' => [$fake->record($a, Fake::projectData(['name' => 'A']), revision: 1)]]);

    expect(Project::count())->toBe(2)
        ->and(SyncTombstone::count())->toBe(0);
});

test('a record truly absent from a declared-complete session is deleted with an inferred tombstone', function () {
    $fake = Fake::registered($this);
    [$a, $b] = seedTwoProjects($fake, $this);
    $fake->fullSync(['work_items' => [$fake->record((string) Str::uuid(), Fake::workItemData(1), revision: 1)]], type: 'Incremental');
    $this->travel(1)->minutes();

    $fake->fullSync(['projects' => [$fake->record($a, Fake::projectData(['name' => 'A']), revision: 1)]], coverageComplete: true);

    $tombstone = SyncTombstone::sole();

    expect(Project::pluck('source_id')->all())->toBe([$a])
        ->and($tombstone->source_id)->toBe($b)
        ->and($tombstone->origin)->toBe(TombstoneOrigin::Inferred)
        ->and(WorkItem::count())->toBe(1);
});

test('a session drops its membership when it completes and when it fails', function (string $status) {
    $fake = Fake::registered($this);

    $sessionId = $fake->startSession('Full')->json('data.id');
    $fake->sendBatch($sessionId, 1, 'projects', [$fake->record((string) Str::uuid(), Fake::projectData(), revision: 1)])->assertSuccessful();
    expect(SyncSessionRecord::query()->where('sync_session_id', $sessionId)->count())->toBe(1);

    $fake->finishSession($sessionId, $status)->assertSuccessful();

    expect(SyncSessionRecord::query()->where('sync_session_id', $sessionId)->count())->toBe(0);
})->with(['Completed', 'Failed']);

test('a source deletion applies in an incremental session', function () {
    $fake = Fake::registered($this);
    [$a] = seedTwoProjects($fake, $this);

    $fake->fullSync(['projects' => [$fake->tombstone($a, 2)]], type: 'Incremental');

    expect(Project::query()->where('source_id', $a)->exists())->toBeFalse()
        ->and(SyncTombstone::sole()->origin)->toBe(TombstoneOrigin::Source);
});

test('a stale deletion leaves a newer row live', function () {
    $fake = Fake::registered($this);
    $id = (string) Str::uuid();
    $fake->fullSync(['projects' => [$fake->record($id, Fake::projectData(), revision: 5)]], type: 'Incremental');

    $fake->fullSync(['projects' => [$fake->tombstone($id, 3)]], type: 'Incremental');

    expect(Project::query()->where('source_id', $id)->exists())->toBeTrue()
        ->and(Project::sole()->source_revision)->toBe(5);
});

test('a stale deletion never lowers an existing tombstone revision', function () {
    $fake = Fake::registered($this);
    $id = (string) Str::uuid();

    $fake->fullSync(['projects' => [$fake->tombstone($id, 7)]], type: 'Incremental');
    $fake->fullSync(['projects' => [$fake->tombstone($id, 4)]], type: 'Incremental');

    expect(SyncTombstone::sole()->source_revision)->toBe(7);
});

test('a stale live record changes nothing', function () {
    $fake = Fake::registered($this);
    $id = (string) Str::uuid();
    $fake->fullSync(['projects' => [$fake->record($id, Fake::projectData(['name' => 'Current']), revision: 5)]], type: 'Incremental');

    $fake->fullSync(['projects' => [$fake->record($id, Fake::projectData(['name' => 'Stale']), revision: 4)]], type: 'Incremental');

    expect(Project::sole()->name)->toBe('Current');
});

test('an epoch change with same or lower revisions updates rows and loses none', function () {
    $fake = Fake::registered($this);
    $a = (string) Str::uuid();
    $b = (string) Str::uuid();
    $fake->fullSync(['projects' => [
        $fake->record($a, Fake::projectData(['name' => 'A old']), revision: 10),
        $fake->record($b, Fake::projectData(['name' => 'B old']), revision: 10),
    ]], type: 'Incremental');
    $this->travel(1)->minutes();

    $fake->epoch = (string) Str::uuid();
    $fake->fullSync(['projects' => [
        $fake->record($a, Fake::projectData(['name' => 'A new']), revision: 10),
        $fake->record($b, Fake::projectData(['name' => 'B new']), revision: 3),
    ]], coverageComplete: true);

    expect(Project::orderBy('name')->pluck('name')->all())->toBe(['A new', 'B new'])
        ->and(Project::pluck('source_epoch')->unique()->all())->toBe([$fake->epoch])
        ->and(SyncTombstone::count())->toBe(0);
});

test('a tombstone from another epoch does not block a live record of the new epoch', function () {
    $fake = Fake::registered($this);
    $id = (string) Str::uuid();
    $fake->fullSync(['projects' => [$fake->tombstone($id, 9)]], type: 'Incremental');

    $fake->epoch = (string) Str::uuid();
    $fake->fullSync(['projects' => [$fake->record($id, Fake::projectData(), revision: 1)]]);

    expect(Project::query()->where('source_id', $id)->exists())->toBeTrue();
});

test('a session under a superseded epoch is refused with its own conflict message', function () {
    $fake = Fake::registered($this);
    $oldEpoch = $fake->epoch;
    $fake->fullSync(['projects' => [$fake->record((string) Str::uuid(), Fake::projectData(), revision: 1)]], type: 'Incremental');

    $fake->epoch = (string) Str::uuid();
    $fake->fullSync(['projects' => [$fake->record((string) Str::uuid(), Fake::projectData(), revision: 1)]]);

    $response = $fake->startSession('Full', epoch: $oldEpoch);

    $response->assertStatus(409)->assertExactJson(['message' => SUPERSEDED_EPOCH_MESSAGE]);
    expect(str_starts_with($response->json('message'), 'Source epoch changed for ['))->toBeFalse();
});

test('an incremental batch on a new epoch keeps the epoch-changed message word for word', function () {
    $fake = Fake::registered($this);
    $fake->fullSync(['projects' => [$fake->record((string) Str::uuid(), Fake::projectData(), revision: 1)]], type: 'Incremental');

    $sessionId = $fake->startSession('Incremental', epoch: (string) Str::uuid())->json('data.id');

    $fake->sendBatch($sessionId, 1, 'projects', [$fake->record((string) Str::uuid(), Fake::projectData(), revision: 2)])
        ->assertStatus(409)
        ->assertExactJson(['message' => 'Source epoch changed for [projects]; a full synchronization is required.']);
});

test('every applied row stores the session epoch and a row with no epoch is overwritten at the same revision', function () {
    $fake = Fake::registered($this);
    $id = (string) Str::uuid();
    $fake->fullSync(['projects' => [$fake->record($id, Fake::projectData(['name' => 'Before']), revision: 4)]], type: 'Incremental');

    expect(Project::sole()->source_epoch)->toBe($fake->epoch);

    Project::query()->update(['source_epoch' => null]);
    $fake->fullSync(['projects' => [$fake->record($id, Fake::projectData(['name' => 'After']), revision: 4)]], type: 'Incremental');

    expect(Project::sole()->name)->toBe('After')
        ->and(Project::sole()->source_epoch)->toBe($fake->epoch);
});

test('a row written by another session while a declared-complete full session is open is not deleted', function () {
    $fake = Fake::registered($this);
    [$a, $b] = seedTwoProjects($fake, $this);

    $fullId = $fake->startSession('Full')->json('data.id');
    $fake->sendBatch($fullId, 1, 'projects', [
        $fake->record($a, Fake::projectData(['name' => 'A']), revision: 1),
        $fake->record($b, Fake::projectData(['name' => 'B']), revision: 1),
    ])->assertSuccessful();

    $this->travel(1)->seconds();
    $created = (string) Str::uuid();
    $fake->fullSync(['projects' => [$fake->record($created, Fake::projectData(['name' => 'X']), revision: 2)]], type: 'Incremental');

    $fake->finishSession($fullId, coverageComplete: true)->assertSuccessful();

    expect(Project::query()->where('source_id', $created)->exists())->toBeTrue()
        ->and(SyncTombstone::query()->where('source_id', $created)->exists())->toBeFalse();
});

test('starting a session never removes the membership of an active session', function () {
    $fake = Fake::registered($this);
    [$a, $b] = seedTwoProjects($fake, $this);

    $fullId = $fake->startSession('Full')->json('data.id');
    $fake->sendBatch($fullId, 1, 'projects', [
        $fake->record($a, Fake::projectData(['name' => 'A']), revision: 1),
        $fake->record($b, Fake::projectData(['name' => 'B']), revision: 1),
    ])->assertSuccessful();

    $this->travel(2)->hours();
    $fake->startSession('Incremental')->assertCreated();

    expect(SyncSessionRecord::query()->where('sync_session_id', $fullId)->count())->toBe(2);

    $fake->finishSession($fullId, coverageComplete: true)->assertSuccessful();

    expect(Project::count())->toBe(2);
});

test('an unfinished session idle for 24 hours is closed as abandoned without touching sync health', function () {
    $fake = Fake::registered($this);
    [$a, $b] = seedTwoProjects($fake, $this);

    $staleId = $fake->startSession('Full')->json('data.id');
    $fake->sendBatch($staleId, 1, 'projects', [$fake->record($a, Fake::projectData(['name' => 'A']), revision: 1)])->assertSuccessful();
    $health = Installation::sole()->only(['last_successful_sync_at', 'last_failed_sync_at', 'last_sync_error']);

    $this->travel(25)->hours();
    $fake->startSession('Incremental')->assertCreated();

    $stale = SyncSession::find($staleId);
    expect($stale->status)->toBe(SyncSessionStatus::Failed)
        ->and($stale->error_message)->toBe('Abandoned: no activity for 24 hours')
        ->and(SyncSessionRecord::query()->where('sync_session_id', $staleId)->count())->toBe(0)
        ->and(Installation::sole()->only(['last_successful_sync_at', 'last_failed_sync_at', 'last_sync_error']))->toEqual($health);

    $fake->finishSession($staleId, coverageComplete: true)->assertSuccessful();

    expect(Project::count())->toBe(2);
});

test('the first session adopts the epoch, a full session on a new epoch supersedes it', function () {
    $fake = Fake::registered($this);
    $installation = Installation::sole();
    $first = $fake->epoch;

    $fake->startSession('Incremental')->assertCreated();

    expect(SyncEpoch::query()->where('installation_id', $installation->id)->current()->pluck('source_epoch')->all())->toBe([$first]);

    $fake->epoch = (string) Str::uuid();
    $fake->fullSync(['projects' => [$fake->record((string) Str::uuid(), Fake::projectData(), revision: 1)]]);

    expect(SyncEpoch::query()->where('installation_id', $installation->id)->current()->pluck('source_epoch')->all())->toBe([$fake->epoch])
        ->and(SyncEpoch::query()->where('source_epoch', $first)->value('superseded_at'))->not->toBeNull();

    $fake->startSession('Incremental', epoch: $first)->assertStatus(409)->assertJsonPath('message', SUPERSEDED_EPOCH_MESSAGE);
});

test('a repeated client request id keeps returning its session after its epoch is superseded', function () {
    $fake = Fake::registered($this);
    $requestId = (string) Str::uuid();
    $oldEpoch = $fake->epoch;
    $original = $fake->startSession('Incremental', $requestId)->json('data.id');

    $fake->epoch = (string) Str::uuid();
    $fake->fullSync(['projects' => [$fake->record((string) Str::uuid(), Fake::projectData(), revision: 1)]]);

    $fake->startSession('Incremental', $requestId, $oldEpoch)->assertOk()->assertJsonPath('data.id', $original);
});

test('a second complete of the same declared-complete full session deletes nothing', function () {
    $fake = Fake::registered($this);
    [$a, $b] = seedTwoProjects($fake, $this);

    $sessionId = $fake->startSession('Full')->json('data.id');
    $fake->sendBatch($sessionId, 1, 'projects', [
        $fake->record($a, Fake::projectData(['name' => 'A']), revision: 1),
        $fake->record($b, Fake::projectData(['name' => 'B']), revision: 1),
    ])->assertSuccessful();

    // Two overlapping complete requests each loaded the session before either finished it.
    $first = SyncSession::findOrFail($sessionId);
    $second = SyncSession::findOrFail($sessionId);

    app(SyncService::class)->completeSession($first, null, true);
    $result = app(SyncService::class)->completeSession($second, null, true);

    expect(Project::count())->toBe(2)
        ->and(Project::onlyTrashed()->count())->toBe(0)
        ->and(SyncTombstone::count())->toBe(0)
        ->and($result->status)->toBe(SyncSessionStatus::Completed)
        ->and($result->records_deleted)->toBe(0);
});

test('a batch that reaches a session after it finished is refused and leaves no membership', function () {
    $fake = Fake::registered($this);
    [$a] = seedTwoProjects($fake, $this);

    $sessionId = $fake->startSession('Full')->json('data.id');
    $stale = SyncSession::findOrFail($sessionId);

    $fake->finishSession($sessionId, coverageComplete: true)->assertSuccessful();

    $records = [$fake->record($a, Fake::projectData(['name' => 'Late']), revision: 2)];

    expect(fn () => app(SyncService::class)->applyBatch($stale, 1, 'projects', Fake::hashRecords($records), $records))
        ->toThrow(SyncConflictException::class);

    expect(SyncSessionRecord::query()->where('sync_session_id', $sessionId)->count())->toBe(0)
        ->and(SyncSession::findOrFail($sessionId)->status)->toBe(SyncSessionStatus::Completed)
        ->and(Project::query()->where('source_id', $a)->value('name'))->toBe('A');
});
