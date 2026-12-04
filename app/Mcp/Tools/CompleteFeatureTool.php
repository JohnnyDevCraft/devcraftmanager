<?php

namespace App\Mcp\Tools;

use App\Enums\DirectiveType;
use App\Models\Feature;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;

class CompleteFeatureTool extends BaseWriteTool
{
    protected string $name = 'complete_feature';

    protected string $description = 'Queue a directive asking the DevCraft service to complete a Feature. Local workflow confirmation requirements still apply on the installation.';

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

        return $this->queueDirective($user, $feature->installation, DirectiveType::CompleteFeature, [
            'expected_status' => $feature->status->value,
        ], feature: $feature);
    }
}
