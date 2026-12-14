<?php

use App\Enums\FeatureStatus;
use App\Models\Feature;
use App\Models\Installation;
use App\Models\Project;
use App\Models\Repo;
use App\Models\User;
use App\Models\WorkItem;
use App\Models\WorkItemProject;
use Livewire\Livewire;

/*
 * WI-151 R18 and R19: every Feature status is reachable from its project,
 * and no page fails when a live record's parent is soft-deleted.
 */

beforeEach(function () {
    $this->owner = User::factory()->create();
    $this->installation = Installation::factory()->online()->create(['owner_user_id' => $this->owner->id]);
    $this->project = Project::factory()->create(['installation_id' => $this->installation->id, 'name' => 'Parent Project']);
    $this->workItem = WorkItem::factory()->create(['installation_id' => $this->installation->id, 'name' => 'Parent Work Item']);
});

test('a project lists features in all ten statuses', function () {
    foreach (FeatureStatus::cases() as $status) {
        Feature::factory()->create([
            'installation_id' => $this->installation->id, 'project_id' => $this->project->id,
            'work_item_id' => $this->workItem->id, 'status' => $status, 'name' => "Feature in {$status->value}",
        ]);
    }

    $page = Livewire::actingAs($this->owner)->test('pages::projects.show', ['project' => $this->project])->set('tab', 'features');

    expect(FeatureStatus::cases())->toHaveCount(10);

    foreach (FeatureStatus::cases() as $status) {
        $page->assertSee("Feature in {$status->value}");
    }
});

test('a project page renders a link whose work item is deleted', function () {
    WorkItemProject::factory()->create(['installation_id' => $this->installation->id, 'project_id' => $this->project->id, 'work_item_id' => $this->workItem->id]);
    $this->workItem->delete();

    $this->actingAs($this->owner)->get(route('projects.show', $this->project))->assertOk();

    Livewire::actingAs($this->owner)->test('pages::projects.show', ['project' => $this->project])
        ->set('tab', 'work-items')
        ->assertOk()
        ->assertSee('Deleted work item');
});

test('the repositories page renders a repo whose project is deleted', function () {
    Repo::factory()->create(['installation_id' => $this->installation->id, 'project_id' => $this->project->id, 'folder_name' => 'orphaned-repo']);
    $this->project->delete();

    $this->actingAs($this->owner)->get(route('installations.repos', $this->installation))
        ->assertOk()
        ->assertSee('orphaned-repo')
        ->assertSee('Deleted project');
});

test('a feature page renders when its work item and project are deleted', function () {
    $feature = Feature::factory()->create(['installation_id' => $this->installation->id, 'project_id' => $this->project->id, 'work_item_id' => $this->workItem->id]);
    $this->workItem->delete();
    $this->project->delete();

    $this->actingAs($this->owner)->get(route('features.show', $feature))
        ->assertOk()
        ->assertSee('Deleted work item')
        ->assertSee('Deleted project');
});

test('a work item page renders a link to a deleted project', function () {
    WorkItemProject::factory()->create(['installation_id' => $this->installation->id, 'project_id' => $this->project->id, 'work_item_id' => $this->workItem->id]);
    $this->project->delete();

    $this->actingAs($this->owner)->get(route('work-items.show', $this->workItem))
        ->assertOk()
        ->assertSee('Deleted project');
});
