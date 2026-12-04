<?php

use App\Models\Feature;
use App\Models\Installation;
use App\Models\Project;
use App\Models\SyncSession;
use App\Models\User;
use App\Models\WorkItem;
use Illuminate\Support\Str;

/**
 * @return array{0: User, 1: Installation, 2: Project, 3: WorkItem, 4: Feature}
 */
function themedScreensContext(): array
{
    $user = User::factory()->create();
    $installation = Installation::factory()->online()->create(['owner_user_id' => $user->id]);
    $project = Project::factory()->create(['installation_id' => $installation->id, 'name' => 'Beacon Project']);
    $workItem = WorkItem::factory()->create(['installation_id' => $installation->id, 'number' => 77, 'name' => 'Beacon work item']);
    $feature = Feature::factory()->create([
        'installation_id' => $installation->id,
        'project_id' => $project->id,
        'work_item_id' => $workItem->id,
        'name' => 'Beacon feature',
    ]);

    SyncSession::create([
        'installation_id' => $installation->id,
        'client_request_id' => (string) Str::uuid(),
        'sync_type' => 'Full',
        'status' => 'Completed',
        'source_epoch' => (string) Str::uuid(),
        'records_received' => 3,
        'records_created' => 3,
        'records_updated' => 0,
        'records_deleted' => 0,
        'started_at' => now()->subMinute(),
        'completed_at' => now(),
    ]);

    return [$user, $installation, $project, $workItem, $feature];
}

test('every themed screen still renders for an authorised user', function (string $routeName, string $parameter, string $title) {
    [$user, $installation, $project, $workItem, $feature] = themedScreensContext();

    $parameters = match ($parameter) {
        'installation' => [$installation],
        'project' => [$project],
        'workItem' => [$workItem],
        'feature' => [$feature],
        default => [],
    };

    $this->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->get(route($routeName, $parameters))
        ->assertOk()
        ->assertSee('<title>', false)
        ->assertSee($title.' - DevCraft Manager');
})->with([
    'dashboard' => ['dashboard', '', 'Dashboard'],
    'blocked' => ['blocked', '', 'Blocked Work'],
    'installation overview' => ['installations.show', 'installation', 'Installation'],
    'board' => ['installations.board', 'installation', 'Feature Board'],
    'work items' => ['installations.work-items', 'installation', 'Work Items'],
    'projects' => ['installations.projects', 'installation', 'Projects'],
    'repo groups' => ['installations.repo-groups', 'installation', 'Repository Groups'],
    'repositories' => ['installations.repos', 'installation', 'Repositories'],
    'installation blocked' => ['installations.blocked', 'installation', 'Blocked Work'],
    'directives' => ['installations.directives', 'installation', 'Directives'],
    'sync history' => ['installations.sync-history', 'installation', 'Synchronization History'],
    'work item' => ['work-items.show', 'workItem', 'Work Item'],
    'feature' => ['features.show', 'feature', 'Feature'],
    'project' => ['projects.show', 'project', 'Project'],
    'profile' => ['profile.edit', '', 'Profile settings'],
    'security' => ['security.edit', '', 'Security settings'],
]);

test('board shows the processing and blocked states', function () {
    [$user, $installation, $project] = themedScreensContext();

    Feature::factory()->create([
        'installation_id' => $installation->id,
        'project_id' => $project->id,
        'status' => 'Implementation',
        'name' => 'Running feature',
        'is_active' => true,
    ]);

    Feature::factory()->blocked()->create([
        'installation_id' => $installation->id,
        'project_id' => $project->id,
        'name' => 'Stuck feature',
        'is_active' => false,
    ]);

    $this->actingAs($user)
        ->get(route('installations.board', $installation))
        ->assertOk()
        ->assertSeeInOrder(['Implementation', 'Running feature', 'Processing', 'Blocked', 'Stuck feature', 'Complete']);
});
