<?php

use App\Enums\DirectiveSource;
use App\Enums\DirectiveStatus;
use App\Enums\DirectiveType;
use App\Models\AuditLog;
use App\Models\Directive;
use App\Models\Feature;
use App\Models\Installation;
use App\Models\Project;
use App\Models\User;
use App\Models\WorkItem;
use App\Services\Directives\DirectiveService;
use Illuminate\Validation\ValidationException;
use Tests\Support\FakeDevCraftInstallation;

function directiveContext(): array
{
    $user = User::factory()->create();
    $installation = Installation::factory()->online()->create(['owner_user_id' => $user->id]);
    $project = Project::factory()->create(['installation_id' => $installation->id]);
    $workItem = WorkItem::factory()->create(['installation_id' => $installation->id]);
    $feature = Feature::factory()->create([
        'installation_id' => $installation->id,
        'project_id' => $project->id,
        'work_item_id' => $workItem->id,
    ]);

    return [$user, $installation, $workItem, $feature, app(DirectiveService::class)];
}

test('queuing a directive persists it and writes an audit log', function () {
    [$user, $installation, $workItem, $feature, $service] = directiveContext();

    $directive = $service->queue($installation, $user, DirectiveType::RunFeature, DirectiveSource::Web, [
        'feature' => $feature,
    ]);

    expect($directive->status)->toBe(DirectiveStatus::Pending)
        ->and($directive->feature_id)->toBe($feature->id)
        ->and(AuditLog::query()->where('directive_id', $directive->id)->where('action', 'directive.queued')->exists())->toBeTrue();
});

test('directives are idempotent per installation and key', function () {
    [$user, $installation, $workItem, $feature, $service] = directiveContext();

    $first = $service->queue($installation, $user, DirectiveType::RunFeature, DirectiveSource::Web, [
        'feature' => $feature,
        'idempotency_key' => 'run-once',
    ]);

    $second = $service->queue($installation, $user, DirectiveType::RunFeature, DirectiveSource::Web, [
        'feature' => $feature,
        'idempotency_key' => 'run-once',
    ]);

    expect($second->id)->toBe($first->id)
        ->and(Directive::count())->toBe(1);
});

test('a directive requiring a feature target rejects a missing target', function () {
    [$user, $installation, , , $service] = directiveContext();

    $service->queue($installation, $user, DirectiveType::RunFeature, DirectiveSource::Web);
})->throws(ValidationException::class);

test('a directive cannot target an entity from another installation', function () {
    [$user, $installation, , , $service] = directiveContext();
    [, , , $foreignFeature] = directiveContext();

    $service->queue($installation, $user, DirectiveType::RunFeature, DirectiveSource::Web, [
        'feature' => $foreignFeature,
    ]);
})->throws(ValidationException::class);

test('move feature requires a valid target status', function () {
    [$user, $installation, , $feature, $service] = directiveContext();

    $service->queue($installation, $user, DirectiveType::MoveFeature, DirectiveSource::Web, [
        'feature' => $feature,
        'target_status' => 'NotAStatus',
    ]);
})->throws(ValidationException::class);

test('a stale directive is rejected when the target status moved on', function () {
    [$user, $installation, , $feature, $service] = directiveContext();

    $feature->forceFill(['status' => 'Implementation'])->save();

    $service->queue($installation, $user, DirectiveType::RunFeature, DirectiveSource::Web, [
        'feature' => $feature->refresh(),
        'expected_status' => 'Discovery',
    ]);
})->throws(ValidationException::class);

test('a stale directive is rejected when the target revision moved on', function () {
    [$user, $installation, , $feature, $service] = directiveContext();

    $feature->forceFill(['source_revision' => 10])->save();

    $service->queue($installation, $user, DirectiveType::AddFeatureComment, DirectiveSource::Mcp, [
        'feature' => $feature->refresh(),
        'instructions' => 'A comment',
        'expected_source_revision' => 4,
    ]);
})->throws(ValidationException::class);

test('directives are refused when remote directives are disabled', function () {
    [$user, $installation, , $feature, $service] = directiveContext();

    $installation->forceFill(['remote_directives_enabled' => false])->save();

    $service->queue($installation->refresh(), $user, DirectiveType::RunFeature, DirectiveSource::Web, [
        'feature' => $feature,
    ]);
})->throws(ValidationException::class);

test('the installation receives, acknowledges and completes directives through the api', function () {
    $fake = new FakeDevCraftInstallation($this);
    $fake->register()->assertCreated();

    $installation = Installation::query()->where('installation_key', $fake->installationKey)->sole();
    $installation->forceFill(['remote_directives_enabled' => true])->save();

    $project = Project::factory()->create(['installation_id' => $installation->id]);
    $workItem = WorkItem::factory()->create(['installation_id' => $installation->id]);
    $feature = Feature::factory()->create([
        'installation_id' => $installation->id,
        'project_id' => $project->id,
        'work_item_id' => $workItem->id,
    ]);

    $directive = app(DirectiveService::class)->queue(
        $installation,
        $fake->user,
        DirectiveType::RunFeature,
        DirectiveSource::Web,
        ['feature' => $feature],
    );

    $pending = $fake->pendingDirectives();
    $pending->assertOk();
    expect($pending->json('data.0.id'))->toBe($directive->id)
        ->and($pending->json('data.0.feature_source_id'))->toBe($feature->source_id);

    $fake->acknowledgeDirective($directive->id)
        ->assertOk()
        ->assertJsonPath('data.status', 'Acknowledged');

    $fake->reportDirectiveEvent($directive->id, [
        'source_event_id' => (string) Str::uuid(),
        'new_status' => 'InProgress',
    ])->assertCreated();

    $fake->reportDirectiveEvent($directive->id, [
        'source_event_id' => (string) Str::uuid(),
        'new_status' => 'Completed',
        'result' => ['feature_status' => 'Clarification'],
    ])->assertCreated();

    $directive->refresh();
    expect($directive->status)->toBe(DirectiveStatus::Completed)
        ->and($directive->completed_at)->not->toBeNull()
        ->and($directive->result)->toBe(['feature_status' => 'Clarification']);
});

test('directive events deduplicate by source event id', function () {
    $fake = new FakeDevCraftInstallation($this);
    $fake->register()->assertCreated();

    $installation = Installation::query()->where('installation_key', $fake->installationKey)->sole();
    $directive = Directive::factory()->create([
        'installation_id' => $installation->id,
        'issued_by_user_id' => $fake->user->id,
    ]);

    $eventId = (string) Str::uuid();

    $fake->reportDirectiveEvent($directive->id, ['source_event_id' => $eventId, 'new_status' => 'InProgress'])->assertCreated();
    $fake->reportDirectiveEvent($directive->id, ['source_event_id' => $eventId, 'new_status' => 'InProgress'])->assertCreated();

    expect($directive->events()->count())->toBe(1);
});

test('expired directives are not delivered and are marked expired', function () {
    $fake = new FakeDevCraftInstallation($this);
    $fake->register()->assertCreated();

    $installation = Installation::query()->where('installation_key', $fake->installationKey)->sole();
    $directive = Directive::factory()->create([
        'installation_id' => $installation->id,
        'issued_by_user_id' => $fake->user->id,
        'expires_at' => now()->subMinute(),
    ]);

    $pending = $fake->pendingDirectives();
    $pending->assertOk();

    expect($pending->json('data'))->toBeEmpty()
        ->and($directive->refresh()->status)->toBe(DirectiveStatus::Expired);
});

test('an installation cannot see another installations directives', function () {
    $first = new FakeDevCraftInstallation($this);
    $first->register()->assertCreated();
    $second = new FakeDevCraftInstallation($this);
    $second->register()->assertCreated();

    $firstInstallation = Installation::query()->where('installation_key', $first->installationKey)->sole();

    $directive = Directive::factory()->create([
        'installation_id' => $firstInstallation->id,
        'issued_by_user_id' => $first->user->id,
    ]);

    $second->acknowledgeDirective($directive->id)->assertNotFound();
    expect($second->pendingDirectives()->json('data'))->toBeEmpty();
});
