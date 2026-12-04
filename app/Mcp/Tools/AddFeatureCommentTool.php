<?php

namespace App\Mcp\Tools;

use App\Enums\DirectiveType;
use App\Models\Feature;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;

class AddFeatureCommentTool extends BaseWriteTool
{
    protected string $name = 'add_feature_comment';

    protected string $description = 'Queue a directive adding a comment to a Feature. The comment appears in the Feature log after the DevCraft service applies it.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'feature_id' => $schema->string()->description('The feature id.')->required(),
            'comment' => $schema->string()->description('The comment text.')->required(),
        ];
    }

    protected function execute(Request $request, User $user): Response|ResponseFactory
    {
        $validated = $request->validate([
            'feature_id' => ['required', 'uuid'],
            'comment' => ['required', 'string', 'max:20000'],
        ]);

        $feature = $this->findAccessible(Feature::class, $user, $validated['feature_id']);

        return $this->queueDirective($user, $feature->installation, DirectiveType::AddFeatureComment, [
            'instructions' => $validated['comment'],
        ], feature: $feature);
    }
}
