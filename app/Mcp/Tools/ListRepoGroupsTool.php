<?php

namespace App\Mcp\Tools;

use App\Models\RepoGroup;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;

class ListRepoGroupsTool extends BaseTool
{
    protected string $name = 'list_repo_groups';

    protected string $description = 'List the Repository Groups of one DevCraft installation in operator-defined order.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'system_id' => $schema->string()->description('The installation id from list_systems.')->required(),
        ];
    }

    protected function execute(Request $request, User $user): Response|ResponseFactory
    {
        $validated = $request->validate(['system_id' => ['required', 'uuid']]);

        $installation = $this->installationFor($user, $validated['system_id']);

        return Response::structured([
            'repo_groups' => $installation->repoGroups()
                ->withCount('repos')
                ->orderBy('sort_order')
                ->get()
                ->map(fn (RepoGroup $group): array => [
                    'id' => $group->id,
                    'name' => $group->name,
                    'path' => $group->path,
                    'for_prs' => $group->for_prs,
                    'sort_order' => $group->sort_order,
                    'repo_count' => $group->repos_count,
                ])->all(),
        ]);
    }
}
