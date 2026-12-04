<?php

namespace App\Mcp\Tools;

use App\Enums\DirectiveType;
use App\Models\User;
use App\Models\WorkItem;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;

class DismissWorkItemErrorTool extends BaseWriteTool
{
    protected string $name = 'dismiss_work_item_error';

    protected string $description = 'Queue a directive dismissing a Work Item\'s current error on its DevCraft installation.';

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

        return $this->queueDirective($user, $workItem->installation, DirectiveType::DismissWorkItemError, [], workItem: $workItem);
    }
}
