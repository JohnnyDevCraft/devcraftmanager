<?php

namespace App\Services\Sync\Appliers;

use App\Enums\ProjectLinkSource;
use App\Models\Installation;
use App\Models\Project;
use App\Models\WorkItem;
use App\Models\WorkItemProject;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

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

    /**
     * A link removed and added again in DevCraft arrives with a new source id
     * for the same work item and project; it takes over the existing row.
     */
    public function findReusableRow(array $attributes, Installation $installation): ?Model
    {
        return $this->linkFor($attributes['work_item_id'], $attributes['project_id']);
    }

    public function guardUpdate(Model $existing, array $attributes): void
    {
        $holder = $this->linkFor($attributes['work_item_id'], $attributes['project_id']);

        if ($holder !== null && ! $holder->is($existing)) {
            throw ValidationException::withMessages([
                'project_source_id' => 'Another link already joins this work item and project.',
            ]);
        }
    }

    protected function linkFor(string $workItemId, string $projectId): ?WorkItemProject
    {
        return WorkItemProject::withTrashed()
            ->where('work_item_id', $workItemId)
            ->where('project_id', $projectId)
            ->first();
    }
}
