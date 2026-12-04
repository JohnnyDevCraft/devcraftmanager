<?php

namespace App\Mcp\Tools;

use App\Enums\DirectiveType;
use App\Enums\FeatureStatus;
use App\Models\Feature;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;

class MoveFeatureTool extends BaseWriteTool
{
    protected string $name = 'move_feature';

    protected string $description = 'Queue a directive moving a Feature to a specific workflow status. The DevCraft service enforces its local workflow rules and may reject the move.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'feature_id' => $schema->string()->description('The feature id.')->required(),
            'target_status' => $schema->string()->enum(array_column(FeatureStatus::lifecycleStatuses(), 'value'))->description('The workflow status to move to.')->required(),
            'instructions' => $schema->string()->description('Optional instructions for the move.'),
        ];
    }

    protected function execute(Request $request, User $user): Response|ResponseFactory
    {
        $validated = $request->validate([
            'feature_id' => ['required', 'uuid'],
            'target_status' => ['required', Rule::enum(FeatureStatus::class)],
            'instructions' => ['nullable', 'string', 'max:20000'],
        ]);

        $feature = $this->findAccessible(Feature::class, $user, $validated['feature_id']);

        return $this->queueDirective($user, $feature->installation, DirectiveType::MoveFeature, [
            'target_status' => $validated['target_status'],
            'instructions' => $validated['instructions'] ?? null,
            'expected_status' => $feature->status->value,
        ], feature: $feature);
    }
}
