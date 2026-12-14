<?php

use App\Models\Feature;
use App\Models\Project;
use App\Models\Repo;
use App\Models\WorkItem;
use Illuminate\Support\Str;
use Tests\Support\FakeDevCraftInstallation as Fake;

/*
 * WI-151 R9: a project without a remote URL is accepted only when the
 * installation opts it in with local_only: true.
 */

test('a local-only project without a url key is accepted and stored with a null url', function () {
    $fake = Fake::registered($this);

    $fake->fullSync(['projects' => [$fake->record((string) Str::uuid(), Fake::localOnlyProjectData(), revision: 1)]], type: 'Incremental');

    expect(Project::sole()->remote_repo_url)->toBeNull()
        ->and(Project::sole()->isLocalOnly())->toBeTrue();
});

test('a local-only project with a blank or null url is stored with a null url', function (?string $url) {
    $fake = Fake::registered($this);

    $fake->fullSync(['projects' => [$fake->record((string) Str::uuid(), Fake::localOnlyProjectData(['remote_repo_url' => $url]), revision: 1)]], type: 'Incremental');

    expect(Project::sole()->remote_repo_url)->toBeNull();
})->with(['empty' => '', 'whitespace' => '   ', 'null' => null]);

test('a blank url without the local-only flag is rejected as today', function () {
    $fake = Fake::registered($this);
    $sessionId = $fake->startSession('Incremental')->json('data.id');

    $fake->sendBatch($sessionId, 1, 'projects', [
        $fake->record((string) Str::uuid(), Fake::projectData(['remote_repo_url' => '']), revision: 1),
    ])->assertUnprocessable()->assertJsonPath('errors.remote_repo_url.0', 'The remote repo url field is required.');

    expect(Project::count())->toBe(0);
});

test('a non-blank url sent with the local-only flag is stored without credentials', function () {
    $fake = Fake::registered($this);

    $fake->fullSync(['projects' => [$fake->record((string) Str::uuid(), Fake::localOnlyProjectData([
        'remote_repo_url' => 'https://john:token@github.com/example/demo.git',
    ]), revision: 1)]], type: 'Incremental');

    expect(Project::sole()->remote_repo_url)->toBe('https://github.com/example/demo.git')
        ->and(Project::sole()->isLocalOnly())->toBeFalse();
});

test('a project moves between local-only and remote on the same row with its children', function () {
    $fake = Fake::registered($this);
    $projectId = (string) Str::uuid();
    $workItemId = (string) Str::uuid();

    $fake->fullSync([
        'projects' => [$fake->record($projectId, Fake::localOnlyProjectData(), revision: 1)],
        'repo_groups' => [$fake->record($groupId = (string) Str::uuid(), ['name' => 'Group', 'path' => '/repos', 'for_prs' => false, 'sort_order' => 0], revision: 1)],
        'repos' => [$fake->record((string) Str::uuid(), ['project_source_id' => $projectId, 'repo_group_source_id' => $groupId, 'folder_name' => 'pet'], revision: 1)],
        'work_items' => [$fake->record($workItemId, Fake::workItemData(1), revision: 1)],
        'features' => [$fake->record((string) Str::uuid(), Fake::featureData($projectId, $workItemId), revision: 1)],
    ], type: 'Incremental');
    $managerId = Project::sole()->id;

    $fake->fullSync(['projects' => [$fake->record($projectId, Fake::projectData(), revision: 2)]], type: 'Incremental');
    expect(Project::sole()->remote_repo_url)->toBe('https://github.com/example/demo.git');

    $fake->fullSync(['projects' => [$fake->record($projectId, Fake::localOnlyProjectData(), revision: 3)]], type: 'Incremental');

    expect(Project::withTrashed()->sole()->id)->toBe($managerId)
        ->and(Project::sole()->remote_repo_url)->toBeNull()
        ->and(Repo::sole()->project_id)->toBe($managerId)
        ->and(Feature::sole()->project_id)->toBe($managerId)
        ->and(WorkItem::count())->toBe(1);
});
