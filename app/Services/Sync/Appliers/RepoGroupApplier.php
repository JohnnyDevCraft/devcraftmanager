<?php

namespace App\Services\Sync\Appliers;

use App\Models\Installation;
use App\Models\RepoGroup;

class RepoGroupApplier extends EntityApplier
{
    public function modelClass(): string
    {
        return RepoGroup::class;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'path' => ['nullable', 'string'],
            'for_prs' => ['required', 'boolean'],
            'sort_order' => ['required', 'integer'],
        ];
    }

    public function attributes(array $data, Installation $installation): array
    {
        return [
            'name' => $data['name'],
            'path' => $data['path'] ?? null,
            'for_prs' => (bool) $data['for_prs'],
            'sort_order' => (int) $data['sort_order'],
        ];
    }
}
