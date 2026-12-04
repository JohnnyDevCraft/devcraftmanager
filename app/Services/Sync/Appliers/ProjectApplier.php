<?php

namespace App\Services\Sync\Appliers;

use App\Models\Installation;
use App\Models\Project;

class ProjectApplier extends EntityApplier
{
    public function modelClass(): string
    {
        return Project::class;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:400'],
            'description' => ['nullable', 'string'],
            'remote_repo_url' => ['required', 'string', 'max:2048'],
            'architecture' => ['present', 'nullable', 'string'],
            'discovery' => ['nullable', 'string'],
            'theme' => ['nullable', 'string'],
            'design' => ['nullable', 'string'],
            'standards' => ['nullable', 'string'],
            'model' => ['nullable', 'string'],
            'governance' => ['nullable', 'string'],
        ];
    }

    public function attributes(array $data, Installation $installation): array
    {
        return [
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'remote_repo_url' => $this->stripUrlCredentials($data['remote_repo_url']),
            'architecture' => $data['architecture'] ?? '',
            'discovery' => $data['discovery'] ?? null,
            'theme' => $data['theme'] ?? null,
            'design' => $data['design'] ?? null,
            'standards' => $data['standards'] ?? null,
            'model' => $data['model'] ?? null,
            'governance' => $data['governance'] ?? null,
        ];
    }
}
