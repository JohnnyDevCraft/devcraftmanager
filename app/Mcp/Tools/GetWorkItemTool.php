<?php

namespace App\Mcp\Tools;

use App\Models\User;
use App\Models\WorkItem;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;

class GetWorkItemTool extends BaseTool
{
    protected string $name = 'get_work_item';

    protected string $description = 'Get one Work Item: description, reproduction steps, acceptance criteria, linked projects (writes vs reference-only), features, errors and recent workflow history.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'work_item_id' => $schema->string()->description('The work item id from list_work_items.')->required(),
        ];
    }

    protected function execute(Request $request, User $user): Response|ResponseFactory
    {
        $validated = $request->validate(['work_item_id' => ['required', 'uuid']]);

        $workItem = $this->findAccessible(WorkItem::class, $user, $validated['work_item_id']);
        $workItem->load(['workItemProjects.project', 'features']);

        return Response::structured([
            ...$this->workItemSummary($workItem),
            'description' => $workItem->description,
            'repo_steps' => $workItem->repo_steps,
            'acceptance_criteria' => $workItem->acceptance_criteria,
            'date_created' => $workItem->date_created?->toIso8601String(),
            'date_completed' => $workItem->date_completed?->toIso8601String(),
            'last_error_at' => $workItem->last_error_at?->toIso8601String(),
            'error_dismissed' => $workItem->error_dismissed,
            'projects' => $workItem->workItemProjects->map(fn ($link): array => [
                'project_id' => $link->project_id,
                'project' => $link->project?->name,
                'writes' => $link->writes,
                'added_by' => $link->added_by->value,
                'changed_by_agent' => $link->changed_by_agent,
            ])->all(),
            'features' => $workItem->features->map(fn ($feature): array => $this->featureSummary($feature))->all(),
            'workflow_history' => $workItem->workflowHistory()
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
