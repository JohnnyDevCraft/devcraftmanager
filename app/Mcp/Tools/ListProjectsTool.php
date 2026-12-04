<?php

namespace App\Mcp\Tools;

use App\Models\Project;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;

class ListProjectsTool extends BaseTool
{
    protected string $name = 'list_projects';

    protected string $description = 'List the synchronized Projects of one DevCraft installation.';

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
            'projects' => $installation->projects()
                ->orderBy('name')
                ->get()
                ->map(fn (Project $project): array => $this->projectSummary($project))
                ->all(),
        ]);
    }
}
