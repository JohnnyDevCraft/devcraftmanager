<?php

use App\Models\Directive;
use App\Models\Feature;
use App\Models\FeatureDoc;
use App\Models\Installation;
use App\Models\Project;
use App\Models\SyncRejection;
use App\Models\User;
use App\Models\WorkItem;
use Livewire\Livewire;

function webContext(): array
{
    $user = User::factory()->create();
    $installation = Installation::factory()->online()->create(['owner_user_id' => $user->id]);
    $project = Project::factory()->create(['installation_id' => $installation->id, 'name' => 'Alpha Project']);
    $workItem = WorkItem::factory()->create(['installation_id' => $installation->id, 'number' => 42]);
    $feature = Feature::factory()->create([
        'installation_id' => $installation->id,
        'project_id' => $project->id,
        'work_item_id' => $workItem->id,
        'name' => 'Alpha Feature',
    ]);

    return [$user, $installation, $project, $workItem, $feature];
}

test('the global dashboard shows installations and metrics', function () {
    [$user, $installation] = webContext();

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee($installation->name)
        ->assertSee('Active Features');
});

test('installation pages are denied to users without a role', function () {
    [, $installation] = webContext();
    $stranger = User::factory()->create();

    $this->actingAs($stranger)
        ->get(route('installations.show', $installation))
        ->assertForbidden();

    $this->actingAs($stranger)
        ->get(route('installations.board', $installation))
        ->assertForbidden();
});

test('the feature board shows features in their status column', function () {
    [$user, $installation, , , $feature] = webContext();

    $this->actingAs($user)
        ->get(route('installations.board', $installation))
        ->assertOk()
        ->assertSee('Alpha Feature')
        ->assertSee('WI-42');
});

test('requesting a run from the feature board queues a directive', function () {
    [$user, $installation, , , $feature] = webContext();

    Livewire::actingAs($user)
        ->test('pages::installations.board', ['installation' => $installation])
        ->call('requestRun', $feature->id);

    $directive = Directive::sole();
    expect($directive->type->value)->toBe('RunFeature')
        ->and($directive->status->value)->toBe('Pending')
        ->and($directive->source->value)->toBe('Web')
        ->and($directive->feature_id)->toBe($feature->id);
});

test('a viewer cannot queue directives from the board', function () {
    [, $installation, , , $feature] = webContext();

    $viewer = User::factory()->create();
    $installation->installationUsers()->create(['user_id' => $viewer->id, 'role' => 'Viewer']);

    Livewire::actingAs($viewer)
        ->test('pages::installations.board', ['installation' => $installation])
        ->call('requestRun', $feature->id)
        ->assertForbidden();

    expect(Directive::count())->toBe(0);
});

test('work item details render description, links and errors', function () {
    [$user, $installation, $project, $workItem] = webContext();

    $workItem->forceFill([
        'last_error' => 'Something exploded',
        'last_error_at' => now(),
    ])->save();

    $workItem->workItemProjects()->create([
        'installation_id' => $installation->id,
        'source_id' => (string) Str::uuid(),
        'source_revision' => 1,
        'synced_at' => now(),
        'project_id' => $project->id,
        'writes' => true,
        'added_by' => 'Operator',
    ]);

    $this->actingAs($user)
        ->get(route('work-items.show', $workItem))
        ->assertOk()
        ->assertSee('WI-42')
        ->assertSee('Alpha Project')
        ->assertSee('Something exploded');
});

test('feature details show documents with contents', function () {
    [$user, $installation, , , $feature] = webContext();

    $doc = FeatureDoc::factory()->create([
        'installation_id' => $installation->id,
        'feature_id' => $feature->id,
        'type' => 'Spec',
        'contents' => '# Secret Spec Heading',
        'content_hash' => hash('sha256', '# Secret Spec Heading'),
        'content_size_bytes' => strlen('# Secret Spec Heading'),
    ]);

    Livewire::actingAs($user)
        ->test('pages::features.show', ['feature' => $feature])
        ->set('tab', 'documents')
        ->set('doc', $doc->id)
        ->assertSee('Secret Spec Heading');
});

test('project documentation tab renders all seven fields as options', function () {
    [$user, , $project] = webContext();

    $response = Livewire::actingAs($user)
        ->test('pages::projects.show', ['project' => $project])
        ->set('tab', 'documentation');

    foreach (Project::DOCUMENTATION_FIELDS as $field) {
        $response->assertSee($field);
    }
});

test('rendered markdown strips raw html from synchronized documents', function () {
    [$user, , $project] = webContext();

    $project->forceFill(['architecture' => "# Safe\n\n<script>alert('xss')</script>"])->save();

    Livewire::actingAs($user)
        ->test('pages::projects.show', ['project' => $project])
        ->set('tab', 'documentation')
        ->set('docField', 'architecture')
        ->assertSee('Safe')
        ->assertDontSee('<script>', false);
});

test('the blocked work page lists blockers across installations', function () {
    [$user, $installation, $project, $workItem] = webContext();

    Feature::factory()->blocked()->create([
        'installation_id' => $installation->id,
        'project_id' => $project->id,
        'work_item_id' => $workItem->id,
        'name' => 'Stuck Thing',
    ]);

    $this->actingAs($user)
        ->get(route('blocked'))
        ->assertOk()
        ->assertSee('Stuck Thing');
});

test('users cannot see other users data on the dashboard', function () {
    [$user] = webContext();
    [, $foreignInstallation] = webContext();

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertDontSee($foreignInstallation->name);
});

test('a local-only project shows Local-only instead of a repository link', function () {
    [$user, , $project] = webContext();

    Livewire::actingAs($user)
        ->test('pages::projects.show', ['project' => $project])
        ->assertSeeHtml('href="'.$project->remote_repo_url.'"')
        ->assertDontSee('Local-only');

    $project->forceFill(['remote_repo_url' => null])->save();

    Livewire::actingAs($user)
        ->test('pages::projects.show', ['project' => $project->fresh()])
        ->assertSee('Local-only')
        ->assertDontSeeHtml('href=""');
});

test('a partial sync is shown with the open rejection count in the header, overview and dashboard', function () {
    [$user, $installation] = webContext();
    $installation->forceFill([
        'last_successful_sync_at' => now()->subHours(2),
        'last_partial_sync_at' => now()->subMinute(),
        'last_partial_sync_message' => '2 records held',
    ])->save();
    SyncRejection::factory()->count(2)->create(['installation_id' => $installation->id]);
    SyncRejection::factory()->resolved()->create(['installation_id' => $installation->id]);

    $this->actingAs($user)->get(route('installations.show', $installation))
        ->assertOk()
        ->assertSee('Partial sync')
        ->assertSee('2 open rejections')
        ->assertSee('2 records held');

    $this->actingAs($user)->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Partial sync')
        ->assertSee('2 open rejections');
});

test('a recent partial sync keeps the stale data badge away', function () {
    [$user, $installation] = webContext();
    $installation->forceFill([
        'last_successful_sync_at' => now()->subDay(),
        'last_partial_sync_at' => now()->subMinute(),
    ])->save();

    $this->actingAs($user)->get(route('installations.show', $installation))
        ->assertOk()
        ->assertDontSee('Stale data');
});
