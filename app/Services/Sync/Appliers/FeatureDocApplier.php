<?php

namespace App\Services\Sync\Appliers;

use App\Enums\FeatureDocType;
use App\Models\Feature;
use App\Models\FeatureDoc;
use App\Models\Installation;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class FeatureDocApplier extends EntityApplier
{
    public function modelClass(): string
    {
        return FeatureDoc::class;
    }

    public function rules(): array
    {
        return [
            'feature_source_id' => ['required', 'uuid'],
            'type' => ['required', Rule::enum(FeatureDocType::class)],
            'file_name' => ['nullable', 'string'],
            'contents' => ['present', 'nullable', 'string'],
            'content_hash' => ['nullable', 'string', 'size:64'],
        ];
    }

    public function attributes(array $data, Installation $installation): array
    {
        $contents = $data['contents'] ?? '';
        $size = strlen($contents);
        $limit = (int) config('devcraft.sync.max_document_bytes');

        if ($size > $limit) {
            throw ValidationException::withMessages([
                'contents' => "Document exceeds the configured limit of {$limit} bytes.",
            ]);
        }

        $hash = FeatureDoc::hashContents($contents);

        if (isset($data['content_hash']) && ! hash_equals($hash, strtolower($data['content_hash']))) {
            throw ValidationException::withMessages([
                'content_hash' => 'The reported content hash does not match the document contents.',
            ]);
        }

        return [
            'feature_id' => $this->resolveParent(Feature::class, $installation, $data['feature_source_id'], 'feature_source_id')->id,
            'type' => $data['type'],
            'file_name' => $data['file_name'] ?? null,
            'contents' => $contents,
            'content_hash' => $hash,
            'content_size_bytes' => $size,
        ];
    }
}
