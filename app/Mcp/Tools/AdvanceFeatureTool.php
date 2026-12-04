<?php

namespace App\Mcp\Tools;

use App\Enums\DirectiveType;
use App\Enums\FeatureStatus;
use App\Models\Feature;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;

class AdvanceFeatureTool extends BaseWriteTool
{
    protected string $name = 'advance_feature';

    protected string $description = 'Queue a directive moving a Feature to the next lifecycle status (Discovery → Clarification → Research → Planning → Analysis → Implementation → Approval). Fails when the feature is blocked, terminal or already in Approval.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'feature_id' => $schema->string()->description('The feature id.')->required(),
        ];
    }

    protected function execute(Request $request, User $user): Response|ResponseFactory
    {
        $validated = $request->validate(['feature_id' => ['required', 'uuid']]);

        $feature = $this->findAccessible(Feature::class, $user, $validated['feature_id']);

        $lifecycle = FeatureStatus::lifecycleStatuses();
        $index = array_search($feature->status, $lifecycle, true);

        if ($index === false || ! isset($lifecycle[$index + 1])) {
            return Response::error(
                "Feature is in [{$feature->status->value}] and cannot be advanced. Use move_feature, unblock_feature or complete_feature instead."
            );
        }

        return $this->queueDirective($user, $feature->installation, DirectiveType::MoveFeature, [
            'target_status' => $lifecycle[$index + 1]->value,
            'expected_status' => $feature->status->value,
        ], feature: $feature);
    }
}
