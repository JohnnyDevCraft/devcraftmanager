<?php

namespace App\Mcp\Tools;

use App\Enums\DirectiveType;
use App\Enums\FeatureStatus;
use App\Models\Feature;
use App\Models\User;
use App\Models\WorkItem;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;

class SendDirectiveTool extends BaseWriteTool
{
    protected string $name = 'send_directive';

    protected string $description = 'Queue any supported directive type for a DevCraft installation, targeting a Work Item or Feature as the type requires. Prefer the purpose-specific tools when one exists.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'system_id' => $schema->string()->description('The installation id from list_systems.')->required(),
            'type' => $schema->string()->enum(array_column(DirectiveType::cases(), 'value'))->description('The directive type.')->required(),
            'work_item_id' => $schema->string()->description('The target work item id, when the type requires one.'),
            'feature_id' => $schema->string()->description('The target feature id, when the type requires one.'),
            'instructions' => $schema->string()->description('Instructions for the directive.'),
            'target_status' => $schema->string()->enum(array_column(FeatureStatus::cases(), 'value'))->description('Target workflow status for MoveFeature and ReturnFeature.'),
        ];
    }

    protected function execute(Request $request, User $user): Response|ResponseFactory
    {
        $validated = $request->validate([
            'system_id' => ['required', 'uuid'],
            'type' => ['required', Rule::enum(DirectiveType::class)],
            'work_item_id' => ['nullable', 'uuid'],
            'feature_id' => ['nullable', 'uuid'],
            'instructions' => ['nullable', 'string', 'max:20000'],
            'target_status' => ['nullable', Rule::enum(FeatureStatus::class)],
        ]);

        $installation = $this->installationFor($user, $validated['system_id']);

        $workItem = isset($validated['work_item_id'])
            ? $this->findAccessible(WorkItem::class, $user, $validated['work_item_id'])
            : null;

        $feature = isset($validated['feature_id'])
            ? $this->findAccessible(Feature::class, $user, $validated['feature_id'])
            : null;

        return $this->queueDirective($user, $installation, DirectiveType::from($validated['type']), [
            'instructions' => $validated['instructions'] ?? null,
            'target_status' => $validated['target_status'] ?? null,
        ], workItem: $workItem, feature: $feature);
    }
}
