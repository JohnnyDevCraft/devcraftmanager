<?php

namespace App\Mcp\Tools;

use App\Enums\DirectiveType;
use App\Models\Feature;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;

class UnblockFeatureTool extends BaseWriteTool
{
    protected string $name = 'unblock_feature';

    protected string $description = 'Queue a directive asking the DevCraft service to unblock a blocked Feature, optionally with instructions that resolve the blocker.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'feature_id' => $schema->string()->description('The feature id.')->required(),
            'instructions' => $schema->string()->description('Optional instructions resolving the blocker.'),
        ];
    }

    protected function execute(Request $request, User $user): Response|ResponseFactory
    {
        $validated = $request->validate([
            'feature_id' => ['required', 'uuid'],
            'instructions' => ['nullable', 'string', 'max:20000'],
        ]);

        $feature = $this->findAccessible(Feature::class, $user, $validated['feature_id']);

        return $this->queueDirective($user, $feature->installation, DirectiveType::UnblockFeature, [
            'instructions' => $validated['instructions'] ?? null,
            'expected_status' => $feature->status->value,
        ], feature: $feature);
    }
}
