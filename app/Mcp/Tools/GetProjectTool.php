<?php

namespace App\Mcp\Tools;

use App\Enums\FeatureStatus;
use App\Enums\WorkItemStatus;
use App\Models\Project;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;

class GetProjectTool extends BaseTool
{
    protected string $name = 'get_project';

    protected string $description = 'Get one Project with its repositories, repository groups, and counts of active work. Use get_project_documentation for the documentation contents.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'project_id' => $schema->string()->description('The project id from list_projects.')->required(),
        ];
    }

    protected function execute(Request $request, User $user): Response|ResponseFactory
    {
        $validated = $request->validate(['project_id' => ['required', 'uuid']]);

        $project = $this->findAccessible(Project::class, $user, $validated['project_id']);
        $project->load('repos.repoGroup');

        return Response::structured([
            ...$this->projectSummary($project),
            'active_work_items' => $project->workItemProjects()
                ->whereHas('workItem', fn ($query) => $query->whereIn('status', WorkItemStatus::activeStatuses()))
                ->count(),
            'active_features' => $project->features()->whereIn('status', FeatureStatus::activeStatuses())->count(),
            'repositories' => $project->repos->map(fn ($repo): array => [
                'id' => $repo->id,
                'folder_name' => $repo->folder_name,
                'repo_group' => $repo->repoGroup?->name,
                'missing' => $repo->missing,
                'cleanup_status' => $repo->cleanup_status->value,
            ])->all(),
            'documentation_fields' => collect(Project::DOCUMENTATION_FIELDS)
                ->mapWithKeys(fn (string $field): array => [$field => filled($project->{$field})])
                ->all(),
        ]);
    }
}
