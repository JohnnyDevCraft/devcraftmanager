<?php

namespace App\Mcp\Tools;

use App\Enums\DirectiveType;
use App\Models\User;
use App\Models\WorkItem;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;

class MarkWorkItemReadyTool extends BaseWriteTool
{
    protected string $name = 'mark_work_item_ready';

    protected string $description = 'Queue a directive asking the DevCraft service to mark a Work Item Ready. Returns the directive id; poll get_directive_status for the outcome.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'work_item_id' => $schema->string()->description('The work item id.')->required(),
        ];
    }

    protected function execute(Request $request, User $user): Response|ResponseFactory
    {
        $validated = $request->validate(['work_item_id' => ['required', 'uuid']]);

        $workItem = $this->findAccessible(WorkItem::class, $user, $validated['work_item_id']);

        return $this->queueDirective($user, $workItem->installation, DirectiveType::MarkWorkItemReady, [
            'expected_status' => $workItem->status->value,
        ], workItem: $workItem);
    }
}
