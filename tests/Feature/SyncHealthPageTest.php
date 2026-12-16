<?php

use App\Enums\SyncRejectionReason;
use App\Models\Feature;
use App\Models\FeatureDoc;
use App\Models\Installation;
use App\Models\Project;
use App\Models\Repo;
use App\Models\SyncRejection;
use App\Models\User;
use Livewire\Livewire;

/*
 * WI-151 R17: per-type and per-project completeness and every open rejection.
 */

beforeEach(function () {
    $this->owner = User::factory()->create();
    $this->installation = Installation::factory()->online()->create(['owner_user_id' => $this->owner->id]);
});

test('the sync health page counts live and deleted records per type and per project and open rejections per type and reason', function () {
    $alpha = Project::factory()->create(['installation_id' => $this->installation->id, 'name' => 'Alpha']);
    Project::factory()->create(['installation_id' => $this->installation->id, 'name' => 'Gone'])->delete();
    Repo::factory()->count(2)->create(['installation_id' => $this->installation->id, 'project_id' => $alpha->id]);
    Repo::factory()->create(['installation_id' => $this->installation->id, 'project_id' => $alpha->id])->delete();
    $feature = Feature::factory()->create(['installation_id' => $this->installation->id, 'project_id' => $alpha->id]);
    FeatureDoc::factory()->count(3)->create(['installation_id' => $this->installation->id, 'feature_id' => $feature->id]);
    SyncRejection::factory()->count(2)->missingParent()->create(['installation_id' => $this->installation->id, 'entity_type' => 'repos']);
    SyncRejection::factory()->create(['installation_id' => $this->installation->id, 'entity_type' => 'features']);
    SyncRejection::factory()->resolved()->create(['installation_id' => $this->installation->id, 'entity_type' => 'features']);

    $page = Livewire::actingAs($this->owner)->test('pages::installations.sync-health', ['installation' => $this->installation]);

    $byType = collect($page->instance()->countsByType)->keyBy('entity_type');
    $byProject = collect($page->instance()->countsByProject)->keyBy('name');
    $rejections = collect($page->instance()->openRejectionCounts);

    expect($byType['projects'])->toMatchArray(['live' => 1, 'deleted' => 1])
        ->and($byType['repos'])->toMatchArray(['live' => 2, 'deleted' => 1])
        ->and($byType['feature_docs'])->toMatchArray(['live' => 3, 'deleted' => 0])
        ->and($byProject['Alpha']['counts']['repos'])->toBe(['live' => 2, 'deleted' => 1])
        ->and($byProject['Alpha']['counts']['features'])->toBe(['live' => 1, 'deleted' => 0])
        ->and($byProject['Alpha']['counts']['feature_docs'])->toBe(['live' => 3, 'deleted' => 0])
        ->and($byProject['Gone']['deleted'])->toBeTrue()
        ->and($rejections->firstWhere('entity_type', 'repos'))->toMatchArray(['reason' => SyncRejectionReason::MissingParent, 'total' => 2])
        ->and($rejections->firstWhere('entity_type', 'features'))->toMatchArray(['reason' => SyncRejectionReason::InvalidRecord, 'total' => 1]);
});

test('the rejection list paginates more than 500 open rejections', function () {
    SyncRejection::factory()->count(520)->create(['installation_id' => $this->installation->id]);

    $page = Livewire::actingAs($this->owner)->test('pages::installations.sync-health', ['installation' => $this->installation]);

    expect($page->instance()->rejections->total())->toBe(520)
        ->and($page->instance()->rejections->count())->toBe(25)
        ->and($page->instance()->rejections->lastPage())->toBe(21);

    $page->call('gotoPage', 21);

    expect($page->instance()->rejections->count())->toBe(20);
});

test('the rejection list can be searched and filtered by type and reason', function () {
    $needle = SyncRejection::factory()->missingParent()->create(['installation_id' => $this->installation->id, 'entity_type' => 'features']);
    SyncRejection::factory()->create(['installation_id' => $this->installation->id, 'entity_type' => 'features']);
    SyncRejection::factory()->missingParent()->create(['installation_id' => $this->installation->id, 'entity_type' => 'repos']);

    $page = Livewire::actingAs($this->owner)->test('pages::installations.sync-health', ['installation' => $this->installation]);

    expect($page->set('search', $needle->source_id)->instance()->rejections->pluck('id')->all())->toBe([$needle->id]);

    $page->set('search', '')->set('entityType', 'features');
    expect($page->instance()->rejections->total())->toBe(2);

    $page->set('reason', 'missing_parent');
    expect($page->instance()->rejections->pluck('id')->all())->toBe([$needle->id]);
});

test('the sync health page is limited to users who may view the installation', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('installations.sync-health', $this->installation))
        ->assertForbidden();

    $viewer = User::factory()->create();
    $this->installation->installationUsers()->create(['user_id' => $viewer->id, 'role' => 'Viewer']);

    $this->actingAs($viewer)
        ->get(route('installations.sync-health', $this->installation))
        ->assertOk()
        ->assertSee('Open rejections');
});

test('the installation navigation links to the sync health page', function () {
    $this->actingAs($this->owner)
        ->get(route('installations.show', $this->installation))
        ->assertOk()
        ->assertSee(route('installations.sync-health', $this->installation));
});
