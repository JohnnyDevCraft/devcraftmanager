<?php

namespace App\Services\Sync\Appliers;

use App\Enums\FeatureLogType;
use App\Enums\FeatureStatus;
use App\Models\Feature;
use App\Models\FeatureLog;
use App\Models\Installation;
use Illuminate\Validation\Rule;

class FeatureLogApplier extends EntityApplier
{
    public function modelClass(): string
    {
        return FeatureLog::class;
    }

    public function rules(): array
    {
        return [
            'feature_source_id' => ['required', 'uuid'],
            'type' => ['required', Rule::enum(FeatureLogType::class)],
            'status' => ['required', Rule::enum(FeatureStatus::class)],
            'content' => ['nullable', 'string'],
            'log_date' => ['nullable', 'date'],
            'author_name' => ['nullable', 'string', 'max:255'],
            'author_type' => ['nullable', 'string', 'max:32'],
        ];
    }

    public function attributes(array $data, Installation $installation): array
    {
        return [
            'feature_id' => $this->resolveParent(Feature::class, $installation, $data['feature_source_id'], 'feature_source_id')->id,
            'type' => $data['type'],
            'status' => $data['status'],
            'content' => $data['content'] ?? null,
            'log_date' => $data['log_date'] ?? null,
            'author_name' => $data['author_name'] ?? null,
            'author_type' => $data['author_type'] ?? null,
        ];
    }
}
