<?php

namespace App\Mcp\Tools;

use App\Models\Directive;
use App\Models\Feature;
use App\Models\Installation;
use App\Models\Project;
use App\Models\User;
use App\Models\WorkItem;
use App\Services\BlockerService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tool;

abstract class BaseTool extends Tool
{
    /**
     * The Passport scope required to call this tool.
     */
    protected string $requiredScope = 'mcp:read';

    final public function handle(Request $request): Response|ResponseFactory
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return Response::error('Unauthenticated.');
        }

        $token = $user->token();

        if ($token !== null && ! $token->can($this->requiredScope)) {
            return Response::error("This operation requires the [{$this->requiredScope}] scope.");
        }

        try {
            return $this->execute($request, $user);
        } catch (ModelNotFoundException) {
            return Response::error('The requested record was not found or is not accessible to you.');
        } catch (AuthorizationException) {
            return Response::error('You are not authorized to perform this operation.');
        }
    }

    abstract protected function execute(Request $request, User $user): Response|ResponseFactory;

    protected function installationFor(User $user, string $installationId, string $ability = 'view'): Installation
    {
        $installation = Installation::query()->findOrFail($installationId);

        Gate::forUser($user)->authorize($ability, $installation);

        return $installation;
    }

    /**
     * Ids of every installation the user may view.
     *
     * @return Collection<int, string>
     */
    protected function visibleInstallationIds(User $user)
    {
        return app(BlockerService::class)->visibleInstallationIds($user);
    }

    /**
     * Find a synchronized record and verify the user can view its installation.
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  class-string<TModel>  $class
     * @return TModel
     */
    protected function findAccessible(string $class, User $user, string $id)
    {
        $model = $class::query()->findOrFail($id);

        $installation = Installation::query()->findOrFail($model->getAttribute('installation_id'));

        Gate::forUser($user)->authorize('view', $installation);

        return $model;
    }

    /**
     * @return array<string, mixed>
     */
    protected function installationSummary(Installation $installation): array
    {
        return [
            'id' => $installation->id,
            'name' => $installation->name,
            'hostname' => $installation->hostname,
            'status' => $installation->status()->value,
            'is_enabled' => $installation->is_enabled,
            'remote_directives_enabled' => $installation->remote_directives_enabled,
            'active_work_count' => $installation->active_work_count,
            'last_heartbeat_at' => $installation->last_heartbeat_at?->toIso8601String(),
            'last_successful_sync_at' => $installation->last_successful_sync_at?->toIso8601String(),
            'last_partial_sync_at' => $installation->last_partial_sync_at?->toIso8601String(),
            'last_sync_partial' => $installation->lastSyncWasPartial(),
            'open_rejection_count' => $installation->openRejectionCount(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function workItemSummary(WorkItem $workItem): array
    {
        return [
            'id' => $workItem->id,
            'installation_id' => $workItem->installation_id,
            'number' => $workItem->number,
            'display_number' => $workItem->display_number,
            'name' => $workItem->name,
            'status' => $workItem->status->value,
            'system' => $workItem->system->value,
            'automation_level' => $workItem->automation_level->value,
            'external_id' => $workItem->external_id,
            'external_url' => $workItem->external_url,
            'has_active_error' => $workItem->hasActiveError(),
            'last_error' => $workItem->hasActiveError() ? $workItem->last_error : null,
            'synced_at' => $workItem->synced_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function featureSummary(Feature $feature): array
    {
        return [
            'id' => $feature->id,
            'installation_id' => $feature->installation_id,
            'name' => $feature->name,
            'status' => $feature->status->value,
            'project_id' => $feature->project_id,
            'work_item_id' => $feature->work_item_id,
            'repo_id' => $feature->repo_id,
            'repo_group' => $feature->repoGroup()?->name,
            'branch' => $feature->branch,
            'is_active' => $feature->is_active,
            'run_requested' => $feature->run_requested,
            'pull_request_url' => $feature->pull_request_url,
            'status_changed_at' => $feature->status_changed_at?->toIso8601String(),
            'synced_at' => $feature->synced_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function projectSummary(Project $project): array
    {
        return [
            'id' => $project->id,
            'installation_id' => $project->installation_id,
            'name' => $project->name,
            'description' => $project->description,
            'remote_repo_url' => $project->isLocalOnly() ? null : $project->remote_repo_url,
            'local_only' => $project->isLocalOnly(),
            'synced_at' => $project->synced_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function directiveSummary(Directive $directive): array
    {
        return [
            'id' => $directive->id,
            'installation_id' => $directive->installation_id,
            'type' => $directive->type->value,
            'source' => $directive->source->value,
            'status' => $directive->status->value,
            'work_item_id' => $directive->work_item_id,
            'feature_id' => $directive->feature_id,
            'last_error' => $directive->last_error,
            'result' => $directive->result,
            'created_at' => $directive->created_at?->toIso8601String(),
            'completed_at' => $directive->completed_at?->toIso8601String(),
        ];
    }
}
