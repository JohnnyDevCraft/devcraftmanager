<?php

use App\Models\Feature;
use App\Models\Project;
use App\Models\SyncSessionRecord;
use App\Models\SyncTombstone;
use App\Models\WorkItem;
use App\Models\WorkItemProject;
use Illuminate\Support\Str;
use Tests\Support\FakeDevCraftInstallation as Fake;

/*
 * WI-151 end-to-end scenarios: initial, incremental, repeated, large,
 * interrupted and concurrent synchronizations converge.
 */

test('initial, incremental and repeated syncs of the same data converge without duplicates', function () {
    $fake = Fake::registered($this);
    $projectId = (string) Str::uuid();
    $workItemId = (string) Str::uuid();
    $linkId = (string) Str::uuid();
    $featureId = (string) Str::uuid();
    $entities = fn (int $revision): array => [
        'projects' => [$fake->record($projectId, Fake::projectData(), revision: $revision)],
        'work_items' => [$fake->record($workItemId, Fake::workItemData(1), revision: $revision)],
        'work_item_projects' => [$fake->record($linkId, ['work_item_source_id' => $workItemId, 'project_source_id' => $projectId, 'writes' => true], revision: $revision)],
        'features' => [$fake->record($featureId, Fake::featureData($projectId, $workItemId), revision: $revision)],
    ];

    $fake->fullSync($entities(1), coverageComplete: true);
    $this->travel(1)->minutes();
    $fake->fullSync($entities(2), type: 'Incremental');
    $this->travel(1)->minutes();
    $fake->fullSync($entities(2), type: 'Incremental');
    $fake->fullSync($entities(2), coverageComplete: true);

    expect(Project::withTrashed()->count())->toBe(1)
        ->and(WorkItem::withTrashed()->count())->toBe(1)
        ->and(WorkItemProject::count())->toBe(1)
        ->and(Feature::count())->toBe(1)
        ->and(SyncTombstone::count())->toBe(0);
});

test('a declared-complete full session of more than 500 records split across batches deletes nothing it sent', function () {
    $fake = Fake::registered($this);
    $records = collect(range(1, 620))->map(fn (int $n): array => $fake->record((string) Str::uuid(), Fake::projectData(['name' => "Project {$n}"]), revision: $n))->all();
    $send = function (array $records) use ($fake): void {
        $sessionId = $fake->startSession('Full')->json('data.id');
        foreach (array_chunk($records, 500) as $index => $chunk) {
            $fake->sendBatch($sessionId, $index + 1, 'projects', $chunk)->assertSuccessful();
        }
        $fake->finishSession($sessionId, coverageComplete: true)->assertSuccessful();
    };

    $send($records);
    $this->travel(1)->minutes();
    $send($records);

    expect(Project::count())->toBe(620)
        ->and(SyncTombstone::count())->toBe(0);
});

test('an interrupted session infers nothing and a restarted session converges', function () {
    $fake = Fake::registered($this);
    $a = (string) Str::uuid();
    $b = (string) Str::uuid();
    $fake->fullSync(['projects' => [
        $fake->record($a, Fake::projectData(['name' => 'A']), revision: 1),
        $fake->record($b, Fake::projectData(['name' => 'B']), revision: 1),
    ]], type: 'Incremental');
    $this->travel(1)->minutes();

    $interrupted = $fake->startSession('Full')->json('data.id');
    $fake->sendBatch($interrupted, 1, 'projects', [$fake->record($a, Fake::projectData(['name' => 'A']), revision: 1)])->assertSuccessful();

    $restarted = $fake->startSession('Full')->json('data.id');
    $fake->sendBatch($restarted, 1, 'projects', [
        $fake->record($a, Fake::projectData(['name' => 'A']), revision: 1),
        $fake->record($b, Fake::projectData(['name' => 'B2']), revision: 2),
    ])->assertSuccessful();
    $fake->finishSession($restarted, coverageComplete: true)->assertSuccessful();

    expect(Project::orderBy('name')->pluck('name')->all())->toBe(['A', 'B2'])
        ->and(SyncSessionRecord::query()->where('sync_session_id', $interrupted)->count())->toBe(1);
});

test('a record changed during an open full session keeps its newer revision and is not deleted', function () {
    $fake = Fake::registered($this);
    $id = (string) Str::uuid();
    $fake->fullSync(['projects' => [$fake->record($id, Fake::projectData(['name' => 'Original']), revision: 1)]], type: 'Incremental');
    $this->travel(1)->minutes();

    $fullId = $fake->startSession('Full')->json('data.id');
    $fake->fullSync(['projects' => [$fake->record($id, Fake::projectData(['name' => 'Edited']), revision: 5)]], type: 'Incremental');
    $fake->sendBatch($fullId, 1, 'projects', [$fake->record($id, Fake::projectData(['name' => 'Original']), revision: 1)])->assertSuccessful();
    $fake->finishSession($fullId, coverageComplete: true)->assertSuccessful();

    expect(Project::sole()->name)->toBe('Edited')
        ->and(Project::sole()->source_revision)->toBe(5)
        ->and(SyncTombstone::count())->toBe(0);
});
