<?php

namespace App\Mcp\Tools;

use App\Enums\WorkItemStatus;
use App\Models\User;
use App\Models\WorkItem;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;

class ListWorkItemsTool extends BaseTool
{
    protected string $name = 'list_work_items';

    protected string $description = 'List the Work Items of one DevCraft installation, optionally filtered by status (Unapproved, Ready, InProgress, Blocked, Complete, Canceled).';

    public function schema(JsonSchema $schema): array
    {
        return [
            'system_id' => $schema->string()->description('The installation id from list_systems.')->required(),
            'status' => $schema->string()->enum(array_column(WorkItemStatus::cases(), 'value'))->description('Optional status filter.'),
            'limit' => $schema->integer()->description('Maximum items to return (default 50, max 200).'),
        ];
    }

    protected function execute(Request $request, User $user): Response|ResponseFactory
    {
        $validated = $request->validate([
            'system_id' => ['required', 'uuid'],
            'status' => ['nullable', Rule::enum(WorkItemStatus::class)],
            'limit' => ['nullable', 'integer', 'min:1', 'max:200'],
        ]);

        $installation = $this->installationFor($user, $validated['system_id']);

        return Response::structured([
            'work_items' => $installation->workItems()
                ->when(isset($validated['status']), fn ($query) => $query->where('status', $validated['status']))
                ->orderByDesc('date_created')
                ->limit($validated['limit'] ?? 50)
                ->get()
                ->map(fn (WorkItem $workItem): array => $this->workItemSummary($workItem))
                ->all(),
        ]);
    }
}
