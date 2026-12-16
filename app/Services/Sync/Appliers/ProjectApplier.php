<?php

namespace App\Services\Sync\Appliers;

use App\Models\Installation;
use App\Models\Project;
use Illuminate\Support\Facades\Validator;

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
            'local_only' => ['sometimes', 'boolean'],
            'architecture' => ['present', 'nullable', 'string'],
            'discovery' => ['nullable', 'string'],
            'theme' => ['nullable', 'string'],
            'design' => ['nullable', 'string'],
            'standards' => ['nullable', 'string'],
            'model' => ['nullable', 'string'],
            'governance' => ['nullable', 'string'],
        ];
    }

    /**
     * A project without a remote URL is accepted only when the installation
     * opts it in with local_only: true. Without the flag, the URL stays
     * required with today's message.
     */
    public function validate(array $data): array
    {
        $rules = $this->rules();

        if (($data['local_only'] ?? false) === true) {
            $rules['remote_repo_url'] = ['nullable', 'string', 'max:2048'];
        }

        return Validator::make($data, $rules)->validate();
    }

    public function attributes(array $data, Installation $installation): array
    {
        $remoteRepoUrl = $data['remote_repo_url'] ?? null;

        return [
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'remote_repo_url' => blank($remoteRepoUrl) ? null : $this->stripUrlCredentials($remoteRepoUrl),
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
