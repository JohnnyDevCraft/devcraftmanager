<?php

namespace App\Mcp\Tools;

use App\Enums\FeatureStatus;
use App\Models\Feature;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;

class ListFeaturesTool extends BaseTool
{
    protected string $name = 'list_features';

    protected string $description = 'List the Features of one DevCraft installation, optionally filtered by workflow status or project, oldest-in-stage first.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'system_id' => $schema->string()->description('The installation id from list_systems.')->required(),
            'status' => $schema->string()->enum(array_column(FeatureStatus::cases(), 'value'))->description('Optional workflow status filter.'),
            'project_id' => $schema->string()->description('Optional project id filter.'),
            'limit' => $schema->integer()->description('Maximum features to return (default 50, max 200).'),
        ];
    }

    protected function execute(Request $request, User $user): Response|ResponseFactory
    {
        $validated = $request->validate([
            'system_id' => ['required', 'uuid'],
            'status' => ['nullable', Rule::enum(FeatureStatus::class)],
            'project_id' => ['nullable', 'uuid'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:200'],
        ]);

        $installation = $this->installationFor($user, $validated['system_id']);

        return Response::structured([
            'features' => $installation->features()
                ->with(['repo.repoGroup', 'workItem'])
                ->when(isset($validated['status']), fn ($query) => $query->where('status', $validated['status']))
                ->when(isset($validated['project_id']), fn ($query) => $query->where('project_id', $validated['project_id']))
                ->orderBy('status_changed_at')
                ->limit($validated['limit'] ?? 50)
                ->get()
                ->map(fn (Feature $feature): array => [
                    ...$this->featureSummary($feature),
                    'work_item_number' => $feature->workItem?->display_number,
                ])->all(),
        ]);
    }
}
