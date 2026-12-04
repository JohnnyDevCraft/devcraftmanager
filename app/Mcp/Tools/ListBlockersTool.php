<?php

namespace App\Mcp\Tools;

use App\Models\User;
use App\Services\BlockerService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;

class ListBlockersTool extends BaseTool
{
    protected string $name = 'list_blockers';

    protected string $description = 'List blocked work across your installations (or one installation): blocked Features with their latest Block log, blocked Work Items and undismissed errors, and repository cleanup failures affecting active work.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'system_id' => $schema->string()->description('Optional installation id to scope to one system.'),
        ];
    }

    protected function execute(Request $request, User $user): Response|ResponseFactory
    {
        $validated = $request->validate(['system_id' => ['nullable', 'uuid']]);

        $ids = isset($validated['system_id'])
            ? collect([$this->installationFor($user, $validated['system_id'])->id])
            : $this->visibleInstallationIds($user);

        $blockers = app(BlockerService::class);

        return Response::structured([
            'blocked_features' => $blockers->blockedFeatures($ids)->map(fn ($feature): array => [
                ...$this->featureSummary($feature),
                'installation' => $feature->installation->name,
                'block_reason' => $feature->logs->first()?->content,
                'blocked_since' => $feature->status_changed_at?->toIso8601String(),
            ])->all(),
            'blocked_work_items' => $blockers->blockedWorkItems($ids)->map(fn ($workItem): array => [
                ...$this->workItemSummary($workItem),
                'installation' => $workItem->installation->name,
            ])->all(),
            'repo_cleanup_failures' => $blockers->failedRepoCleanups($ids)->map(fn ($repo): array => [
                'id' => $repo->id,
                'installation' => $repo->installation->name,
                'folder_name' => $repo->folder_name,
                'project' => $repo->project?->name,
                'cleanup_error' => $repo->cleanup_error,
                'affected_active_features' => $repo->features->count(),
            ])->all(),
        ]);
    }
}
