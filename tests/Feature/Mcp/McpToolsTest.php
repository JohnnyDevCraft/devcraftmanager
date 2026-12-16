<?php

use App\Enums\DirectiveStatus;
use App\Mcp\Servers\DevCraftManagerServer;
use App\Mcp\Tools\AddFeatureCommentTool;
use App\Mcp\Tools\AdvanceFeatureTool;
use App\Mcp\Tools\GetFeatureDocumentTool;
use App\Mcp\Tools\GetProjectDocumentationTool;
use App\Mcp\Tools\GetProjectTool;
use App\Mcp\Tools\GetSystemStatusTool;
use App\Mcp\Tools\ListBlockersTool;
use App\Mcp\Tools\ListFeatureDocumentsTool;
use App\Mcp\Tools\ListProjectsTool;
use App\Mcp\Tools\ListSystemsTool;
use App\Mcp\Tools\RunFeatureTool;
use App\Models\Directive;
use App\Models\Feature;
use App\Models\FeatureDoc;
use App\Models\Installation;
use App\Models\Project;
use App\Models\SyncRejection;
use App\Models\User;
use App\Models\WorkItem;
use Laravel\Passport\Passport;

function mcpContext(array $installationAttributes = []): array
{
    $user = User::factory()->create();
    $installation = Installation::factory()->online()->create([
        'owner_user_id' => $user->id,
        ...$installationAttributes,
    ]);
    $project = Project::factory()->create(['installation_id' => $installation->id]);
    $workItem = WorkItem::factory()->create(['installation_id' => $installation->id]);
    $feature = Feature::factory()->create([
        'installation_id' => $installation->id,
        'project_id' => $project->id,
        'work_item_id' => $workItem->id,
    ]);

    return [$user, $installation, $project, $workItem, $feature];
}

test('the mcp endpoint requires authentication', function () {
    $this->postJson('/mcp', [
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'tools/list',
    ])->assertUnauthorized();
});

test('list_systems returns only installations the user may view', function () {
    [$user, $installation] = mcpContext();
    [, $foreignInstallation] = mcpContext();

    Passport::actingAs($user, ['mcp:read']);

    $response = DevCraftManagerServer::tool(ListSystemsTool::class);

    $response->assertOk()
        ->assertSee($installation->id)
        ->assertDontSee($foreignInstallation->id);
});

test('read tools require the mcp:read scope', function () {
    [$user] = mcpContext();

    Passport::actingAs($user, ['sync']);

    DevCraftManagerServer::tool(ListSystemsTool::class)
        ->assertHasErrors(['This operation requires the [mcp:read] scope.']);
});

test('project documentation can be read by type or in full', function () {
    [$user, , $project] = mcpContext();
    $project->forceFill(['architecture' => '# Arch doc', 'governance' => '# Gov doc'])->save();

    Passport::actingAs($user, ['mcp:read']);

    DevCraftManagerServer::tool(GetProjectDocumentationTool::class, [
        'project_id' => $project->id,
        'type' => 'architecture',
    ])->assertOk()->assertSee('# Arch doc')->assertDontSee('# Gov doc');

    DevCraftManagerServer::tool(GetProjectDocumentationTool::class, [
        'project_id' => $project->id,
    ])->assertOk()->assertSee('# Arch doc')->assertSee('# Gov doc');
});

test('feature documents list metadata without contents and retrieval is bounded', function () {
    [$user, $installation, , , $feature] = mcpContext();

    $contents = str_repeat('0123456789', 50);
    $doc = FeatureDoc::factory()->create([
        'installation_id' => $installation->id,
        'feature_id' => $feature->id,
        'contents' => $contents,
        'content_hash' => hash('sha256', $contents),
        'content_size_bytes' => strlen($contents),
    ]);

    Passport::actingAs($user, ['mcp:read']);

    DevCraftManagerServer::tool(ListFeatureDocumentsTool::class, ['feature_id' => $feature->id])
        ->assertOk()
        ->assertSee($doc->id)
        ->assertDontSee('0123456789012345');

    $chunk = DevCraftManagerServer::tool(GetFeatureDocumentTool::class, [
        'document_id' => $doc->id,
        'offset' => 10,
        'length' => 20,
    ]);

    $chunk->assertOk()
        ->assertSee('"returned_bytes":20')
        ->assertSee('"has_more":true');
});

test('a user cannot read another users feature documents', function () {
    [$user] = mcpContext();
    [, $foreignInstallation, , , $foreignFeature] = mcpContext();

    $doc = FeatureDoc::factory()->create([
        'installation_id' => $foreignInstallation->id,
        'feature_id' => $foreignFeature->id,
    ]);

    Passport::actingAs($user, ['mcp:read']);

    DevCraftManagerServer::tool(GetFeatureDocumentTool::class, ['document_id' => $doc->id])
        ->assertHasErrors(['You are not authorized to perform this operation.']);
});

test('list_blockers aggregates blocked work', function () {
    [$user, $installation, $project, $workItem] = mcpContext();

    Feature::factory()->blocked()->create([
        'installation_id' => $installation->id,
        'project_id' => $project->id,
        'work_item_id' => $workItem->id,
        'name' => 'Stuck feature',
    ]);

    WorkItem::factory()->withError()->create([
        'installation_id' => $installation->id,
        'name' => 'Erroring work item',
    ]);

    Passport::actingAs($user, ['mcp:read']);

    DevCraftManagerServer::tool(ListBlockersTool::class)
        ->assertOk()
        ->assertSee('Stuck feature')
        ->assertSee('Erroring work item');
});

test('write tools require the mcp:write scope', function () {
    [$user, , , , $feature] = mcpContext();

    Passport::actingAs($user, ['mcp:read']);

    DevCraftManagerServer::tool(RunFeatureTool::class, ['feature_id' => $feature->id])
        ->assertHasErrors(['This operation requires the [mcp:write] scope.']);
});

test('run_feature queues a directive and reports it as pending, not completed', function () {
    [$user, $installation, , , $feature] = mcpContext();

    Passport::actingAs($user, ['mcp:read', 'mcp:write']);

    $response = DevCraftManagerServer::tool(RunFeatureTool::class, ['feature_id' => $feature->id]);

    $response->assertOk()->assertSee('"status":"Pending"');

    $directive = Directive::sole();
    expect($directive->type->value)->toBe('RunFeature')
        ->and($directive->status)->toBe(DirectiveStatus::Pending)
        ->and($directive->source->value)->toBe('MCP')
        ->and($directive->feature_id)->toBe($feature->id);

    $response->assertSee($directive->id);
});

test('advance_feature targets the next lifecycle status', function () {
    [$user, , , , $feature] = mcpContext();
    $feature->forceFill(['status' => 'Planning'])->save();

    Passport::actingAs($user, ['mcp:read', 'mcp:write']);

    DevCraftManagerServer::tool(AdvanceFeatureTool::class, ['feature_id' => $feature->refresh()->id])->assertOk();

    expect(Directive::sole()->target_status)->toBe('Analysis');
});

test('advance_feature refuses blocked features', function () {
    [$user, , , , $feature] = mcpContext();
    $feature->forceFill(['status' => 'Blocked'])->save();

    Passport::actingAs($user, ['mcp:read', 'mcp:write']);

    DevCraftManagerServer::tool(AdvanceFeatureTool::class, ['feature_id' => $feature->refresh()->id])
        ->assertHasErrors();

    expect(Directive::count())->toBe(0);
});

test('write tools refuse installations with remote directives disabled', function () {
    [$user, $installation, , , $feature] = mcpContext(['remote_directives_enabled' => false]);

    Passport::actingAs($user, ['mcp:read', 'mcp:write']);

    DevCraftManagerServer::tool(AddFeatureCommentTool::class, [
        'feature_id' => $feature->id,
        'comment' => 'Hello',
    ])->assertHasErrors(['Remote directives are disabled for this installation.']);
});

test('a viewer cannot queue directives', function () {
    [$owner, $installation, , , $feature] = mcpContext();

    $viewer = User::factory()->create();
    $installation->installationUsers()->create([
        'user_id' => $viewer->id,
        'role' => 'Viewer',
    ]);

    Passport::actingAs($viewer, ['mcp:read', 'mcp:write']);

    DevCraftManagerServer::tool(RunFeatureTool::class, ['feature_id' => $feature->id])
        ->assertHasErrors(['You are not authorized to perform this operation.']);
});

test('project tools report a local-only project with a null url', function () {
    [$user, $installation, $project] = mcpContext();
    $project->forceFill(['remote_repo_url' => null])->save();

    Passport::actingAs($user, ['mcp:read']);

    DevCraftManagerServer::tool(GetProjectTool::class, ['project_id' => $project->id])
        ->assertOk()
        ->assertSee('"remote_repo_url":null')
        ->assertSee('"local_only":true');

    DevCraftManagerServer::tool(ListProjectsTool::class, ['system_id' => $installation->id])
        ->assertOk()
        ->assertSee('"local_only":true');
});

test('project tools report a remote project as not local-only', function () {
    [$user, , $project] = mcpContext();

    Passport::actingAs($user, ['mcp:read']);

    DevCraftManagerServer::tool(GetProjectTool::class, ['project_id' => $project->id])
        ->assertOk()
        ->assertSee('"local_only":false');
});

test('system status reports a partial sync and the open rejection count', function () {
    [$user, $installation] = mcpContext([
        'last_successful_sync_at' => now()->subHour(),
        'last_partial_sync_at' => now()->subMinute(),
        'last_partial_sync_message' => '1 record held',
    ]);
    SyncRejection::factory()->create(['installation_id' => $installation->id]);

    Passport::actingAs($user, ['mcp:read']);

    DevCraftManagerServer::tool(GetSystemStatusTool::class, ['system_id' => $installation->id])
        ->assertOk()
        ->assertSee('"last_sync_partial":true')
        ->assertSee('"open_rejection_count":1')
        ->assertSee('"last_partial_sync_message":"1 record held"');
});
