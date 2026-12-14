<?php

use App\Models\Feature;
use App\Models\FeatureDoc;
use App\Models\FeatureLog;
use App\Models\Project;
use App\Models\Repo;
use App\Models\RepoGroup;
use App\Models\SyncTombstone;
use App\Models\WorkflowHistory;
use App\Models\WorkItem;
use App\Models\WorkItemProject;
use Illuminate\Support\Str;
use Pest\TestSuite;
use Tests\Support\FakeDevCraftInstallation;
use Tests\TestCase;

function registeredFake(TestSuite|TestCase $test): FakeDevCraftInstallation
{
    $fake = new FakeDevCraftInstallation($test);
    $fake->register()->assertCreated();

    return $fake;
}

test('a full synchronization creates every entity type', function () {
    $fake = registeredFake($this);

    $projectId = (string) Str::uuid();
    $groupId = (string) Str::uuid();
    $repoId = (string) Str::uuid();
    $workItemId = (string) Str::uuid();
    $linkId = (string) Str::uuid();
    $featureId = (string) Str::uuid();
    $docId = (string) Str::uuid();
    $logId = (string) Str::uuid();

    $fake->fullSync([
        'projects' => [$fake->record($projectId, FakeDevCraftInstallation::projectData())],
        'repo_groups' => [$fake->record($groupId, ['name' => 'Group 1', 'path' => '/repos/g1', 'for_prs' => false, 'sort_order' => 0])],
        'repos' => [$fake->record($repoId, ['project_source_id' => $projectId, 'repo_group_source_id' => $groupId, 'folder_name' => 'demo'])],
        'work_items' => [$fake->record($workItemId, FakeDevCraftInstallation::workItemData(25))],
        'work_item_projects' => [$fake->record($linkId, ['work_item_source_id' => $workItemId, 'project_source_id' => $projectId, 'writes' => true])],
        'features' => [$fake->record($featureId, FakeDevCraftInstallation::featureData($projectId, $workItemId, ['repo_source_id' => $repoId, 'branch' => 'john/story/WI-25-demo']))],
        'feature_docs' => [$fake->record($docId, FakeDevCraftInstallation::featureDocData($featureId, '# Spec contents'))],
        'feature_logs' => [$fake->record($logId, ['feature_source_id' => $featureId, 'type' => 'Comment', 'status' => 'Discovery', 'content' => 'Kickoff note', 'log_date' => now()->toIso8601String()])],
    ]);

    expect(Project::count())->toBe(1)
        ->and(RepoGroup::count())->toBe(1)
        ->and(Repo::count())->toBe(1)
        ->and(WorkItem::count())->toBe(1)
        ->and(WorkItemProject::count())->toBe(1)
        ->and(Feature::count())->toBe(1)
        ->and(FeatureDoc::count())->toBe(1)
        ->and(FeatureLog::count())->toBe(1);

    $feature = Feature::sole();
    expect($feature->repoGroup()?->name)->toBe('Group 1')
        ->and($feature->workItem->display_number)->toBe('WI-25');

    $doc = FeatureDoc::sole();
    expect($doc->content_hash)->toBe(hash('sha256', '# Spec contents'))
        ->and($doc->content_size_bytes)->toBe(strlen('# Spec contents'));
});

test('embedded credentials are stripped from repository urls', function () {
    $fake = registeredFake($this);

    $fake->fullSync([
        'projects' => [$fake->record((string) Str::uuid(), FakeDevCraftInstallation::projectData([
            'remote_repo_url' => 'https://john:secret-token@github.com/example/demo.git',
        ]))],
    ]);

    expect(Project::sole()->remote_repo_url)->toBe('https://github.com/example/demo.git');
});

test('incremental synchronization updates only newer revisions and records workflow history', function () {
    $fake = registeredFake($this);

    $workItemId = (string) Str::uuid();
    $fake->fullSync([
        'work_items' => [$fake->record($workItemId, FakeDevCraftInstallation::workItemData(7, ['status' => 'Ready']), revision: 5)],
    ]);

    // A stale (older revision) update must be ignored.
    $fake->fullSync([
        'work_items' => [$fake->record($workItemId, FakeDevCraftInstallation::workItemData(7, ['status' => 'Canceled']), revision: 3)],
    ], type: 'Incremental');

    expect(WorkItem::sole()->status->value)->toBe('Ready');

    // A newer revision applies and the transition is recorded as observed.
    $fake->fullSync([
        'work_items' => [$fake->record($workItemId, FakeDevCraftInstallation::workItemData(7, ['status' => 'InProgress']), revision: 9)],
    ], type: 'Incremental');

    expect(WorkItem::sole()->status->value)->toBe('InProgress');

    $history = WorkflowHistory::sole();
    expect($history->previous_status)->toBe('Ready')
        ->and($history->new_status)->toBe('InProgress')
        ->and($history->occurred_at)->toBeNull()
        ->and($history->observed_at)->not->toBeNull();
});

test('re-sending the same batch is acknowledged without reprocessing', function () {
    $fake = registeredFake($this);

    $projectId = (string) Str::uuid();
    $records = [$fake->record($projectId, FakeDevCraftInstallation::projectData(), revision: 1)];

    $session = $fake->startSession('Full');
    $sessionId = $session->json('data.id');

    $fake->sendBatch($sessionId, 1, 'projects', $records)->assertSuccessful();
    $fake->sendBatch($sessionId, 1, 'projects', $records)
        ->assertSuccessful()
        ->assertJsonPath('session.records_received', 1);

    expect(Project::count())->toBe(1);
});

test('a duplicate batch number with different content is rejected', function () {
    $fake = registeredFake($this);

    $session = $fake->startSession('Full');
    $sessionId = $session->json('data.id');

    $fake->sendBatch($sessionId, 1, 'projects', [
        $fake->record((string) Str::uuid(), FakeDevCraftInstallation::projectData(), revision: 1),
    ])->assertSuccessful();

    $fake->sendBatch($sessionId, 1, 'projects', [
        $fake->record((string) Str::uuid(), FakeDevCraftInstallation::projectData(['name' => 'Other']), revision: 2),
    ])->assertStatus(409);
});

test('re-sending a session start with the same client request id returns the same session', function () {
    $fake = registeredFake($this);
    $requestId = (string) Str::uuid();

    $first = $fake->startSession('Full', $requestId);
    $first->assertCreated();

    $second = $fake->startSession('Full', $requestId);
    $second->assertOk();

    expect($second->json('data.id'))->toBe($first->json('data.id'));
});

test('explicit deletions tombstone the record and stale requests cannot recreate it', function () {
    $fake = registeredFake($this);

    $projectId = (string) Str::uuid();
    $fake->fullSync([
        'projects' => [$fake->record($projectId, FakeDevCraftInstallation::projectData(), revision: 1)],
    ]);

    $fake->fullSync([
        'projects' => [$fake->record($projectId, [], revision: 5, deleted: true)],
    ], type: 'Incremental');

    expect(Project::count())->toBe(0)
        ->and(Project::withTrashed()->count())->toBe(1)
        ->and(SyncTombstone::count())->toBe(1);

    // A stale update (older revision than the tombstone) must not resurrect it.
    $fake->fullSync([
        'projects' => [$fake->record($projectId, FakeDevCraftInstallation::projectData(), revision: 3)],
    ], type: 'Incremental');

    expect(Project::count())->toBe(0);
});

test('a full snapshot reconciles deletions for records it no longer contains', function () {
    $fake = registeredFake($this);

    $keepId = (string) Str::uuid();
    $dropId = (string) Str::uuid();

    $fake->fullSync([
        'projects' => [
            $fake->record($keepId, FakeDevCraftInstallation::projectData(['name' => 'Keep']), revision: 1),
            $fake->record($dropId, FakeDevCraftInstallation::projectData(['name' => 'Drop']), revision: 1),
        ],
    ]);

    $this->travel(1)->minutes();

    // WI-151: deletions are inferred only when the client declares coverage.
    $fake->fullSync([
        'projects' => [$fake->record($keepId, FakeDevCraftInstallation::projectData(['name' => 'Keep']), revision: 2)],
    ], coverageComplete: true);

    expect(Project::count())->toBe(1)
        ->and(Project::sole()->name)->toBe('Keep')
        ->and(SyncTombstone::query()->where('source_id', $dropId)->exists())->toBeTrue();
});

test('an incremental sync does not reconcile deletions', function () {
    $fake = registeredFake($this);

    $aId = (string) Str::uuid();
    $bId = (string) Str::uuid();

    $fake->fullSync([
        'projects' => [
            $fake->record($aId, FakeDevCraftInstallation::projectData(['name' => 'A']), revision: 1),
            $fake->record($bId, FakeDevCraftInstallation::projectData(['name' => 'B']), revision: 1),
        ],
    ]);

    $this->travel(1)->minutes();

    $fake->fullSync([
        'projects' => [$fake->record($aId, FakeDevCraftInstallation::projectData(['name' => 'A2']), revision: 2)],
    ], type: 'Incremental');

    expect(Project::count())->toBe(2);
});

test('an epoch change requires a full synchronization', function () {
    $fake = registeredFake($this);

    $fake->fullSync([
        'projects' => [$fake->record((string) Str::uuid(), FakeDevCraftInstallation::projectData(), revision: 1)],
    ]);

    // Same installation, new database epoch, incremental: rejected.
    $newEpoch = (string) Str::uuid();
    $session = $fake->startSession('Incremental', epoch: $newEpoch);
    $sessionId = $session->json('data.id');

    $fake->sendBatch($sessionId, 1, 'projects', [
        $fake->record((string) Str::uuid(), FakeDevCraftInstallation::projectData(), revision: 1),
    ])->assertStatus(409);

    // A full sync adopts the new epoch.
    $fake->epoch = $newEpoch;
    $fake->fullSync([
        'projects' => [$fake->record((string) Str::uuid(), FakeDevCraftInstallation::projectData(['name' => 'Fresh']), revision: 1)],
    ]);

    expect(Project::query()->where('name', 'Fresh')->exists())->toBeTrue();
});

test('unchanged documents are deduplicated by revision', function () {
    $fake = registeredFake($this);

    $projectId = (string) Str::uuid();
    $workItemId = (string) Str::uuid();
    $featureId = (string) Str::uuid();
    $docId = (string) Str::uuid();

    $fake->fullSync([
        'projects' => [$fake->record($projectId, FakeDevCraftInstallation::projectData(), revision: 1)],
        'work_items' => [$fake->record($workItemId, FakeDevCraftInstallation::workItemData(1), revision: 1)],
        'features' => [$fake->record($featureId, FakeDevCraftInstallation::featureData($projectId, $workItemId), revision: 1)],
        'feature_docs' => [$fake->record($docId, FakeDevCraftInstallation::featureDocData($featureId, '# Same doc'), revision: 4)],
    ]);

    $firstSyncedAt = FeatureDoc::sole()->synced_at;

    $this->travel(5)->minutes();

    // The service re-sends the document at the same revision; nothing changes.
    $session = $fake->startSession('Incremental');
    $sessionId = $session->json('data.id');
    $fake->sendBatch($sessionId, 1, 'feature_docs', [
        $fake->record($docId, FakeDevCraftInstallation::featureDocData($featureId, '# Same doc'), revision: 4),
    ])->assertSuccessful()->assertJsonPath('session.records_updated', 0);
    $fake->completeSession($sessionId)->assertSuccessful();

    expect(FeatureDoc::sole()->synced_at->toIso8601String())->toBe($firstSyncedAt->toIso8601String());
});

test('a document with a mismatched content hash is rejected', function () {
    $fake = registeredFake($this);

    $projectId = (string) Str::uuid();
    $workItemId = (string) Str::uuid();
    $featureId = (string) Str::uuid();

    $fake->fullSync([
        'projects' => [$fake->record($projectId, FakeDevCraftInstallation::projectData(), revision: 1)],
        'work_items' => [$fake->record($workItemId, FakeDevCraftInstallation::workItemData(2), revision: 1)],
        'features' => [$fake->record($featureId, FakeDevCraftInstallation::featureData($projectId, $workItemId), revision: 1)],
    ]);

    $session = $fake->startSession('Incremental');
    $sessionId = $session->json('data.id');

    $fake->sendBatch($sessionId, 1, 'feature_docs', [
        $fake->record((string) Str::uuid(), [
            'feature_source_id' => $featureId,
            'type' => 'Spec',
            'contents' => 'Actual contents',
            'content_hash' => hash('sha256', 'Different contents'),
        ], revision: 1),
    ])->assertStatus(422);
});

test('documents above the configured size limit are rejected', function () {
    config(['devcraft.sync.max_document_bytes' => 100]);

    $fake = registeredFake($this);

    $projectId = (string) Str::uuid();
    $workItemId = (string) Str::uuid();
    $featureId = (string) Str::uuid();

    $fake->fullSync([
        'projects' => [$fake->record($projectId, FakeDevCraftInstallation::projectData(), revision: 1)],
        'work_items' => [$fake->record($workItemId, FakeDevCraftInstallation::workItemData(3), revision: 1)],
        'features' => [$fake->record($featureId, FakeDevCraftInstallation::featureData($projectId, $workItemId), revision: 1)],
    ]);

    $session = $fake->startSession('Incremental');
    $sessionId = $session->json('data.id');

    $fake->sendBatch($sessionId, 1, 'feature_docs', [
        $fake->record((string) Str::uuid(), FakeDevCraftInstallation::featureDocData($featureId, str_repeat('x', 200)), revision: 1),
    ])->assertStatus(422);
});

test('large documents within the limit synchronize intact', function () {
    $fake = registeredFake($this);

    $projectId = (string) Str::uuid();
    $workItemId = (string) Str::uuid();
    $featureId = (string) Str::uuid();
    $contents = str_repeat("# Heading\n\nParagraph with details.\n", 5000);

    $fake->fullSync([
        'projects' => [$fake->record($projectId, FakeDevCraftInstallation::projectData(), revision: 1)],
        'work_items' => [$fake->record($workItemId, FakeDevCraftInstallation::workItemData(4), revision: 1)],
        'features' => [$fake->record($featureId, FakeDevCraftInstallation::featureData($projectId, $workItemId), revision: 1)],
        'feature_docs' => [$fake->record((string) Str::uuid(), FakeDevCraftInstallation::featureDocData($featureId, $contents), revision: 1)],
    ]);

    $doc = FeatureDoc::sole();
    expect($doc->contents)->toBe($contents)
        ->and($doc->content_size_bytes)->toBe(strlen($contents));
});

test('all seven project documentation fields synchronize', function () {
    $fake = registeredFake($this);

    $fake->fullSync([
        'projects' => [$fake->record((string) Str::uuid(), FakeDevCraftInstallation::projectData([
            'architecture' => '# Arch',
            'discovery' => '# Disc',
            'theme' => '# Theme',
            'design' => '# Design',
            'standards' => '# Std',
            'model' => '# Model',
            'governance' => '# Gov',
        ]), revision: 1)],
    ]);

    $project = Project::sole();
    expect($project->architecture)->toBe('# Arch')
        ->and($project->discovery)->toBe('# Disc')
        ->and($project->theme)->toBe('# Theme')
        ->and($project->design)->toBe('# Design')
        ->and($project->standards)->toBe('# Std')
        ->and($project->model)->toBe('# Model')
        ->and($project->governance)->toBe('# Gov');
});

test('synchronized data is isolated between installations', function () {
    $first = registeredFake($this);
    $second = registeredFake($this);

    $sharedSourceId = (string) Str::uuid();

    $first->fullSync([
        'projects' => [$first->record($sharedSourceId, FakeDevCraftInstallation::projectData(['name' => 'First']), revision: 1)],
    ]);

    $second->fullSync([
        'projects' => [$second->record($sharedSourceId, FakeDevCraftInstallation::projectData(['name' => 'Second']), revision: 1)],
    ]);

    expect(Project::count())->toBe(2);

    // One installation cannot touch another installation's session.
    $session = $first->startSession('Incremental');
    $sessionId = $session->json('data.id');

    $second->authenticate();
    $this->putJson("/api/v1/sync/sessions/{$sessionId}/batches/1", [
        'entity_type' => 'projects',
        'payload_hash' => str_repeat('a', 64),
        'records' => [],
    ], $second->headers())->assertNotFound();
});

test('work item relationships synchronize writes and reference-only links', function () {
    $fake = registeredFake($this);

    $projectA = (string) Str::uuid();
    $projectB = (string) Str::uuid();
    $workItemId = (string) Str::uuid();

    $fake->fullSync([
        'projects' => [
            $fake->record($projectA, FakeDevCraftInstallation::projectData(['name' => 'A']), revision: 1),
            $fake->record($projectB, FakeDevCraftInstallation::projectData(['name' => 'B']), revision: 1),
        ],
        'work_items' => [$fake->record($workItemId, FakeDevCraftInstallation::workItemData(10), revision: 1)],
        'work_item_projects' => [
            $fake->record((string) Str::uuid(), ['work_item_source_id' => $workItemId, 'project_source_id' => $projectA, 'writes' => true], revision: 1),
            $fake->record((string) Str::uuid(), ['work_item_source_id' => $workItemId, 'project_source_id' => $projectB, 'writes' => false, 'added_by' => 'Agent'], revision: 1),
        ],
    ]);

    $workItem = WorkItem::sole();
    $links = $workItem->workItemProjects()->with('project')->get();

    expect($links)->toHaveCount(2)
        ->and($links->firstWhere('writes', true)->project->name)->toBe('A')
        ->and($links->firstWhere('writes', false)->project->name)->toBe('B')
        ->and($links->firstWhere('writes', false)->added_by->value)->toBe('Agent');
});

test('a batch referencing a missing parent fails validation', function () {
    $fake = registeredFake($this);

    $session = $fake->startSession('Full');
    $sessionId = $session->json('data.id');

    $fake->sendBatch($sessionId, 1, 'repos', [
        $fake->record((string) Str::uuid(), [
            'project_source_id' => (string) Str::uuid(),
            'folder_name' => 'orphan',
        ], revision: 1),
    ])->assertStatus(422);
});

test('an interrupted session can resume after reconnection', function () {
    $fake = registeredFake($this);

    $requestId = (string) Str::uuid();
    $projectId = (string) Str::uuid();

    $session = $fake->startSession('Full', $requestId);
    $sessionId = $session->json('data.id');

    $fake->sendBatch($sessionId, 1, 'projects', [
        $fake->record($projectId, FakeDevCraftInstallation::projectData(), revision: 1),
    ])->assertSuccessful();

    // Connection drops; the service restarts the same logical sync.
    $resumed = $fake->startSession('Full', $requestId);
    $resumed->assertOk();
    expect($resumed->json('data.id'))->toBe($sessionId);

    $workItemId = (string) Str::uuid();
    $fake->sendBatch($sessionId, 2, 'work_items', [
        $fake->record($workItemId, FakeDevCraftInstallation::workItemData(11), revision: 1),
    ])->assertSuccessful();

    $fake->completeSession($sessionId)->assertSuccessful();

    expect(Project::count())->toBe(1)->and(WorkItem::count())->toBe(1);

    // Cursors reflect what was applied.
    $fake->authenticate();
    $cursors = $this->getJson('/api/v1/sync/cursors', $fake->headers());
    $cursors->assertOk();
    expect(collect($cursors->json('data'))->pluck('entity_type')->all())
        ->toContain('projects', 'work_items');
});
