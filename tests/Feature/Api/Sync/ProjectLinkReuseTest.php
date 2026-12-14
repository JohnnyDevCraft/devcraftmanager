<?php

use App\Models\SyncTombstone;
use App\Models\WorkItemProject;
use Illuminate\Support\Str;
use Tests\Support\FakeDevCraftInstallation as Fake;

/*
 * WI-151 R8: removing and re-adding a project link gives the link a new
 * source id; Manager reuses the row for the same work item and project.
 */

beforeEach(function () {
    $this->fake = Fake::registered($this);
    $this->project = (string) Str::uuid();
    $this->workItem = (string) Str::uuid();
    $this->oldLink = (string) Str::uuid();
    $this->newLink = (string) Str::uuid();

    $this->fake->fullSync([
        'projects' => [$this->fake->record($this->project, Fake::projectData(), revision: 1)],
        'work_items' => [$this->fake->record($this->workItem, Fake::workItemData(1), revision: 1)],
        'work_item_projects' => [$this->fake->record($this->oldLink, linkPayload($this->workItem, $this->project), revision: 2)],
    ], type: 'Incremental');

    $this->managerId = WorkItemProject::sole()->id;
});

/**
 * @return array<string, mixed>
 */
function linkPayload(string $workItem, string $project, bool $writes = true): array
{
    return ['work_item_source_id' => $workItem, 'project_source_id' => $project, 'writes' => $writes];
}

test('a link removed in one session and re-added in another converges on one row', function () {
    $this->fake->fullSync(['work_item_projects' => [$this->fake->tombstone($this->oldLink, 3)]], type: 'Incremental');
    $this->fake->fullSync(['work_item_projects' => [$this->fake->record($this->newLink, linkPayload($this->workItem, $this->project, false), revision: 4)]], type: 'Incremental');

    $link = WorkItemProject::withTrashed()->sole();
    expect($link->id)->toBe($this->managerId)
        ->and($link->trashed())->toBeFalse()
        ->and($link->source_id)->toBe($this->newLink)
        ->and($link->writes)->toBeFalse();
});

test('a link removed and re-added in one session converges', function () {
    $sessionId = $this->fake->startSession('Incremental')->json('data.id');
    $this->fake->sendBatch($sessionId, 1, 'work_item_projects', [$this->fake->tombstone($this->oldLink, 3)])->assertSuccessful();
    $this->fake->sendBatch($sessionId, 2, 'work_item_projects', [$this->fake->record($this->newLink, linkPayload($this->workItem, $this->project), revision: 4)])->assertSuccessful();
    $this->fake->finishSession($sessionId)->assertSuccessful();

    expect(WorkItemProject::withTrashed()->sole()->only(['id', 'source_id']))->toBe(['id' => $this->managerId, 'source_id' => $this->newLink])
        ->and(WorkItemProject::count())->toBe(1);
});

test('a re-added link that arrives before the old tombstone stays live', function () {
    $this->fake->fullSync(['work_item_projects' => [$this->fake->record($this->newLink, linkPayload($this->workItem, $this->project), revision: 4)]], type: 'Incremental');
    $this->fake->fullSync(['work_item_projects' => [$this->fake->tombstone($this->oldLink, 3)]], type: 'Incremental');

    expect(WorkItemProject::sole()->source_id)->toBe($this->newLink)
        ->and(SyncTombstone::query()->where('source_id', $this->oldLink)->exists())->toBeTrue();
});

test('a stale copy of the old link cannot take the row back', function () {
    $this->fake->fullSync(['work_item_projects' => [$this->fake->record($this->newLink, linkPayload($this->workItem, $this->project), revision: 4)]], type: 'Incremental');

    $this->fake->fullSync(['work_item_projects' => [$this->fake->record($this->oldLink, linkPayload($this->workItem, $this->project, false), revision: 2)]], type: 'Incremental');

    $link = WorkItemProject::withTrashed()->sole();
    expect($link->source_id)->toBe($this->newLink)
        ->and($link->writes)->toBeTrue();
});

test('a live link for the same pair is reused by a new source id without a duplicate', function () {
    $this->fake->fullSync(['work_item_projects' => [$this->fake->record($this->newLink, linkPayload($this->workItem, $this->project), revision: 4)]], type: 'Incremental');

    expect(WorkItemProject::withTrashed()->sole()->only(['id', 'source_id']))->toBe(['id' => $this->managerId, 'source_id' => $this->newLink]);
});

test('moving a link onto a pair another link holds is rejected without a server error', function () {
    $otherProject = (string) Str::uuid();
    $otherLink = (string) Str::uuid();
    $this->fake->fullSync([
        'projects' => [$this->fake->record($otherProject, Fake::projectData(['name' => 'Other']), revision: 5)],
        'work_item_projects' => [$this->fake->record($otherLink, linkPayload($this->workItem, $otherProject), revision: 6)],
    ], type: 'Incremental');

    $sessionId = $this->fake->startSession('Incremental')->json('data.id');

    $this->fake->sendBatch($sessionId, 1, 'work_item_projects', [
        $this->fake->record($otherLink, linkPayload($this->workItem, $this->project), revision: 7),
    ])->assertUnprocessable();

    expect(WorkItemProject::count())->toBe(2);
});
