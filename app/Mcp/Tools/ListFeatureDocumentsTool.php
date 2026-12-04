<?php

namespace App\Mcp\Tools;

use App\Models\Feature;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;

class ListFeatureDocumentsTool extends BaseTool
{
    protected string $name = 'list_feature_documents';

    protected string $description = 'List a Feature\'s synchronized documents as metadata only (type, file name, size, hash, sync time). Use get_feature_document to read a document\'s contents.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'feature_id' => $schema->string()->description('The feature id from list_features.')->required(),
        ];
    }

    protected function execute(Request $request, User $user): Response|ResponseFactory
    {
        $validated = $request->validate(['feature_id' => ['required', 'uuid']]);

        $feature = $this->findAccessible(Feature::class, $user, $validated['feature_id']);

        return Response::structured([
            'feature_id' => $feature->id,
            'documents' => $feature->docs()
                ->select(['id', 'feature_id', 'type', 'file_name', 'content_hash', 'content_size_bytes', 'synced_at'])
                ->orderBy('type')
                ->get()
                ->map(fn ($doc): array => [
                    'id' => $doc->id,
                    'type' => $doc->type->value,
                    'file_name' => $doc->file_name,
                    'content_hash' => $doc->content_hash,
                    'content_size_bytes' => $doc->content_size_bytes,
                    'synced_at' => $doc->synced_at?->toIso8601String(),
                ])->all(),
        ]);
    }
}
