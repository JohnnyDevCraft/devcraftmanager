<?php

namespace App\Services\Sync\Appliers;

use App\Enums\ProjectLinkSource;
use App\Models\Installation;
use App\Models\Project;
use App\Models\WorkItem;
use App\Models\WorkItemProject;
use Illuminate\Validation\Rule;

class WorkItemProjectApplier extends EntityApplier
{
    public function modelClass(): string
    {
        return WorkItemProject::class;
    }

    public function rules(): array
    {
        return [
            'work_item_source_id' => ['required', 'uuid'],
            'project_source_id' => ['required', 'uuid'],
            'writes' => ['required', 'boolean'],
            'added_by' => ['sometimes', Rule::enum(ProjectLinkSource::class)],
            'changed_by_agent' => ['sometimes', 'boolean'],
        ];
    }

    public function attributes(array $data, Installation $installation): array
    {
        return [
            'work_item_id' => $this->resolveParent(WorkItem::class, $installation, $data['work_item_source_id'], 'work_item_source_id')->id,
            'project_id' => $this->resolveParent(Project::class, $installation, $data['project_source_id'], 'project_source_id')->id,
            'writes' => (bool) $data['writes'],
            'added_by' => $data['added_by'] ?? ProjectLinkSource::Operator->value,
            'changed_by_agent' => (bool) ($data['changed_by_agent'] ?? false),
        ];
    }
}
