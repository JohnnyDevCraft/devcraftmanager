<?php

use App\Enums\TombstoneOrigin;
use App\Models\Directive;
use App\Models\Feature;
use App\Models\Installation;
use App\Models\Project;
use App\Models\SyncTombstone;
use App\Models\WorkflowHistory;
use Illuminate\Support\Str;
use Tests\Support\FakeDevCraftInstallation as Fake;

/*
 * WI-151 R5 to R7: inferred tombstones yield to live records, and the
 * inventory lets a client see exactly what Manager holds.
 */

test('a false tombstone kept by the migration backfill is restored with its history', function () {
    $fake = Fake::registered($this);
    $projectId = (string) Str::uuid();
    $workItemId = (string) Str::uuid();
    $featureId = (string) Str::uuid();
    $fake->fullSync([
        'projects' => [$fake->record($projectId, Fake::projectData(), revision: 1)],
        'work_items' => [$fake->record($workItemId, Fake::workItemData(1), revision: 1)],
        'features' => [$fake->record($featureId, Fake::featureData($projectId, $workItemId), revision: 3)],
        'feature_docs' => [$fake->record((string) Str::uuid(), Fake::featureDocData($featureId, '# Spec'), revision: 1)],
        'feature_logs' => [$fake->record((string) Str::uuid(), ['feature_source_id' => $featureId, 'type' => 'Comment', 'status' => 'Discovery', 'content' => 'Note', 'log_date' => now()->toIso8601String()], revision: 1)],
    ], type: 'Incremental');

    $feature = Feature::sole();
    Directive::factory()->create(['installation_id' => $feature->installation_id, 'feature_id' => $feature->id]);
    WorkflowHistory::create(['installation_id' => $feature->installation_id, 'feature_id' => $feature->id, 'previous_status' => 'Discovery', 'new_status' => 'Research', 'observed_at' => now()]);

    // What a pre-WI-151 reconciliation left behind: a trashed row and a
    // tombstone with no source deletion time, backfilled as inferred.
    SyncTombstone::create([
        'installation_id' => $feature->installation_id, 'entity_type' => 'features', 'source_id' => $featureId,
        'source_epoch' => $fake->epoch, 'source_revision' => 3, 'origin' => TombstoneOrigin::Inferred,
        'source_deleted_at' => null, 'received_at' => now(),
    ]);
    $feature->delete();

    $fake->fullSync(['features' => [$fake->record($featureId, Fake::featureData($projectId, $workItemId), revision: 3)]], type: 'Incremental');

    $restored = Feature::sole();
    expect($restored->id)->toBe($feature->id)
        ->and($restored->docs()->count())->toBe(1)
        ->and($restored->logs()->count())->toBe(1)
        ->and($restored->directives()->count())->toBe(1)
        ->and($restored->workflowHistory()->count())->toBe(1)
        ->and(SyncTombstone::count())->toBe(0);
});

test('a newly inferred tombstone is restored by a resend at the same revision', function () {
    $fake = Fake::registered($this);
    $keep = (string) Str::uuid();
    $lost = (string) Str::uuid();
    $fake->fullSync(['projects' => [
        $fake->record($keep, Fake::projectData(['name' => 'Keep']), revision: 1),
        $fake->record($lost, Fake::projectData(['name' => 'Lost']), revision: 2),
    ]], type: 'Incremental');
    $managerId = Project::query()->where('source_id', $lost)->value('id');
    $this->travel(1)->minutes();

    $fake->fullSync(['projects' => [$fake->record($keep, Fake::projectData(['name' => 'Keep']), revision: 1)]], coverageComplete: true);
    expect(Project::query()->where('source_id', $lost)->exists())->toBeFalse();

    $fake->fullSync(['projects' => [$fake->record($lost, Fake::projectData(['name' => 'Lost']), revision: 2)]], type: 'Incremental');

    expect(Project::query()->where('source_id', $lost)->value('id'))->toBe($managerId)
        ->and(SyncTombstone::count())->toBe(0);
});

test('a source tombstone at the same revision still blocks a live record', function () {
    $fake = Fake::registered($this);
    $id = (string) Str::uuid();
    $fake->fullSync(['projects' => [$fake->record($id, Fake::projectData(), revision: 1)]], type: 'Incremental');
    $fake->fullSync(['projects' => [$fake->tombstone($id, 5)]], type: 'Incremental');

    $fake->fullSync(['projects' => [$fake->record($id, Fake::projectData(), revision: 5)]], type: 'Incremental');

    expect(Project::query()->where('source_id', $id)->exists())->toBeFalse();
});

test('the inventory lists live, source-deleted and inferred-deleted records', function () {
    $fake = Fake::registered($this);
    $live = (string) Str::uuid();
    $sourceDeleted = (string) Str::uuid();
    $inferred = (string) Str::uuid();
    $fake->fullSync(['projects' => [
        $fake->record($live, Fake::projectData(), revision: 4),
        $fake->record($sourceDeleted, Fake::projectData(), revision: 1),
        $fake->record($inferred, Fake::projectData(), revision: 1),
    ]], type: 'Incremental');
    $fake->fullSync(['projects' => [$fake->tombstone($sourceDeleted, 6)]], type: 'Incremental');
    $this->travel(1)->minutes();
    $fake->fullSync(['projects' => [$fake->record($live, Fake::projectData(), revision: 4)]], coverageComplete: true);

    $records = collect($fake->inventory('projects')->assertOk()->json('data'))->keyBy('source_id');

    expect($records)->toHaveCount(3)
        ->and($records[$live])->toBe(['source_id' => $live, 'source_revision' => 4, 'source_epoch' => $fake->epoch, 'state' => 'live'])
        ->and($records[$sourceDeleted]['state'])->toBe('source-deleted')
        ->and($records[$sourceDeleted]['source_revision'])->toBe(6)
        ->and($records[$inferred]['state'])->toBe('inferred-deleted');
});

test('the inventory pages through more than 500 records without gaps or duplicates', function () {
    $fake = Fake::registered($this);
    $installation = Installation::sole();
    Project::factory()->count(520)->create(['installation_id' => $installation->id, 'source_epoch' => $fake->epoch]);

    $seen = [];
    $cursor = null;
    $pages = 0;

    do {
        $response = $fake->inventory('projects', $cursor)->assertOk();
        $seen = [...$seen, ...array_column($response->json('data'), 'source_id')];
        $cursor = $response->json('meta.next_cursor');
        $pages++;
    } while ($cursor !== null && $pages < 10);

    expect($pages)->toBe(2)
        ->and($seen)->toHaveCount(520)
        ->and(array_unique($seen))->toHaveCount(520)
        ->and($seen)->toEqualCanonicalizing(Project::pluck('source_id')->all());
});

test('the inventory never returns another installation\'s records', function () {
    $first = Fake::registered($this);
    $second = Fake::registered($this);
    $first->fullSync(['projects' => [$first->record((string) Str::uuid(), Fake::projectData(), revision: 1)]], type: 'Incremental');
    $theirs = (string) Str::uuid();
    $second->fullSync(['projects' => [$second->record($theirs, Fake::projectData(), revision: 1)]], type: 'Incremental');

    $ids = array_column($first->inventory('projects')->assertOk()->json('data'), 'source_id');

    expect($ids)->toHaveCount(1)->not->toContain($theirs);
});

test('the inventory returns identity fields only and validates the entity type', function () {
    $fake = Fake::registered($this);
    $fake->fullSync(['projects' => [$fake->record((string) Str::uuid(), Fake::projectData(), revision: 1)]], type: 'Incremental');

    expect(array_keys($fake->inventory('projects')->assertOk()->json('data.0')))
        ->toBe(['source_id', 'source_revision', 'source_epoch', 'state']);

    $fake->inventory('directives')->assertUnprocessable()->assertJsonValidationErrors('entity_type');
});

test('an id the inventory does not list is created when resent at the same revision', function () {
    $fake = Fake::registered($this);
    $missing = (string) Str::uuid();

    expect($fake->inventory('projects')->json('data'))->toBe([]);

    $fake->fullSync(['projects' => [$fake->record($missing, Fake::projectData(), revision: 7)]], type: 'Incremental');

    expect(Project::sole()->source_id)->toBe($missing);
});

test('a trashed row without a tombstone is inferred-deleted and a resend restores it', function () {
    $fake = Fake::registered($this);
    $id = (string) Str::uuid();
    $fake->fullSync(['projects' => [$fake->record($id, Fake::projectData(), revision: 2)]], type: 'Incremental');
    Project::sole()->delete();

    $fake->inventory('projects')->assertJsonPath('data.0.state', 'inferred-deleted');

    $fake->fullSync(['projects' => [$fake->record($id, Fake::projectData(), revision: 2)]], type: 'Incremental');

    expect(Project::query()->where('source_id', $id)->exists())->toBeTrue();
});

test('a tombstone-only id is not listed and a stale resend of it stays blocked', function () {
    $fake = Fake::registered($this);
    $id = (string) Str::uuid();
    $fake->fullSync(['projects' => [$fake->tombstone($id, 4)]], type: 'Incremental');

    expect($fake->inventory('projects')->json('data'))->toBe([]);

    $fake->fullSync(['projects' => [$fake->record($id, Fake::projectData(), revision: 3)]], type: 'Incremental');

    expect(Project::withTrashed()->count())->toBe(0);
});
