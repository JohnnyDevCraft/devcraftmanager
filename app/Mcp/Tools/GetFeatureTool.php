<?php

namespace App\Mcp\Tools;

use App\Models\Feature;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;

class GetFeatureTool extends BaseTool
{
    protected string $name = 'get_feature';

    protected string $description = 'Get one Feature: description, work item, project, repository, branch, pull request, workflow timing and recent history.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'feature_id' => $schema->string()->description('The feature id from list_features.')->required(),
        ];
    }

    protected function execute(Request $request, User $user): Response|ResponseFactory
    {
        $validated = $request->validate(['feature_id' => ['required', 'uuid']]);

        $feature = $this->findAccessible(Feature::class, $user, $validated['feature_id']);
        $feature->load(['project', 'workItem', 'repo.repoGroup']);

        return Response::structured([
            ...$this->featureSummary($feature),
            'description' => $feature->description,
            'project' => $feature->project?->name,
            'work_item_number' => $feature->workItem?->display_number,
            'repository_folder' => $feature->repo?->folder_name,
            'start_date' => $feature->start_date?->toIso8601String(),
            'complete_date' => $feature->complete_date?->toIso8601String(),
            'workflow_history' => $feature->workflowHistory()
                ->latest('observed_at')->limit(20)->get()
                ->map(fn ($entry): array => [
                    'previous_status' => $entry->previous_status,
                    'new_status' => $entry->new_status,
                    'occurred_at' => $entry->occurred_at?->toIso8601String(),
                    'observed_at' => $entry->observed_at?->toIso8601String(),
                ])->all(),
        ]);
    }
}
