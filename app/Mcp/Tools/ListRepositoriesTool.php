<?php

namespace App\Mcp\Tools;

use App\Models\Repo;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;

class ListRepositoriesTool extends BaseTool
{
    protected string $name = 'list_repositories';

    protected string $description = 'List the repository working copies of one DevCraft installation, optionally filtered by project.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'system_id' => $schema->string()->description('The installation id from list_systems.')->required(),
            'project_id' => $schema->string()->description('Optional project id to filter by.'),
        ];
    }

    protected function execute(Request $request, User $user): Response|ResponseFactory
    {
        $validated = $request->validate([
            'system_id' => ['required', 'uuid'],
            'project_id' => ['nullable', 'uuid'],
        ]);

        $installation = $this->installationFor($user, $validated['system_id']);

        return Response::structured([
            'repositories' => $installation->repos()
                ->with(['project', 'repoGroup'])
                ->when(isset($validated['project_id']), fn ($query) => $query->where('project_id', $validated['project_id']))
                ->orderBy('folder_name')
                ->get()
                ->map(fn (Repo $repo): array => [
                    'id' => $repo->id,
                    'folder_name' => $repo->folder_name,
                    'project_id' => $repo->project_id,
                    'project' => $repo->project?->name,
                    'repo_group_id' => $repo->repo_group_id,
                    'repo_group' => $repo->repoGroup?->name,
                    'missing' => $repo->missing,
                    'cleanup_status' => $repo->cleanup_status->value,
                    'cleanup_error' => $repo->cleanup_error,
                ])->all(),
        ]);
    }
}
