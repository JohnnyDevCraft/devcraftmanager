<?php

namespace App\Services\Sync\Appliers;

use App\Enums\RepoCleanupStatus;
use App\Models\Installation;
use App\Models\Project;
use App\Models\Repo;
use App\Models\RepoGroup;
use Illuminate\Validation\Rule;

class RepoApplier extends EntityApplier
{
    public function modelClass(): string
    {
        return Repo::class;
    }

    public function rules(): array
    {
        return [
            'project_source_id' => ['required', 'uuid'],
            'repo_group_source_id' => ['nullable', 'uuid'],
            'folder_name' => ['required', 'string', 'max:255'],
            'missing' => ['sometimes', 'boolean'],
            'cleanup_status' => ['sometimes', Rule::enum(RepoCleanupStatus::class)],
            'cleanup_error' => ['nullable', 'string'],
            'cleanup_at' => ['nullable', 'date'],
            'cleanup_feature_source_id' => ['nullable', 'uuid'],
        ];
    }

    public function attributes(array $data, Installation $installation): array
    {
        return [
            'project_id' => $this->resolveParent(Project::class, $installation, $data['project_source_id'], 'project_source_id')->id,
            'repo_group_id' => $this->resolveOptionalParent(RepoGroup::class, $installation, $data['repo_group_source_id'] ?? null, 'repo_group_source_id')?->id,
            'folder_name' => $data['folder_name'],
            'missing' => (bool) ($data['missing'] ?? false),
            'cleanup_status' => $data['cleanup_status'] ?? RepoCleanupStatus::None->value,
            'cleanup_error' => $data['cleanup_error'] ?? null,
            'cleanup_at' => $data['cleanup_at'] ?? null,
            'cleanup_feature_source_id' => $data['cleanup_feature_source_id'] ?? null,
        ];
    }
}
