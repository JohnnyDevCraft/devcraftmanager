<?php

namespace App\Services\Sync\Appliers;

use App\Enums\FeatureStatus;
use App\Models\Feature;
use App\Models\Installation;
use App\Models\Project;
use App\Models\Repo;
use App\Models\WorkflowHistory;
use App\Models\WorkItem;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

class FeatureApplier extends EntityApplier
{
    public function modelClass(): string
    {
        return Feature::class;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:400'],
            'description' => ['present', 'nullable', 'string'],
            'start_date' => ['required', 'date'],
            'complete_date' => ['nullable', 'date'],
            'status' => ['required', Rule::enum(FeatureStatus::class)],
            'branch' => ['nullable', 'string', 'max:512'],
            'repo_source_id' => ['nullable', 'uuid'],
            'project_source_id' => ['required', 'uuid'],
            'work_item_source_id' => ['required', 'uuid'],
            'is_active' => ['required', 'boolean'],
            'run_requested' => ['sometimes', 'boolean'],
            'pull_request_url' => ['nullable', 'string', 'max:2048'],
            'status_changed_at' => ['required', 'date'],
        ];
    }

    public function attributes(array $data, Installation $installation): array
    {
        return [
            'name' => $data['name'],
            'description' => $data['description'] ?? '',
            'start_date' => $data['start_date'],
            'complete_date' => $data['complete_date'] ?? null,
            'status' => $data['status'],
            'branch' => $data['branch'] ?? null,
            'repo_id' => $this->resolveOptionalParent(Repo::class, $installation, $data['repo_source_id'] ?? null, 'repo_source_id')?->id,
            'project_id' => $this->resolveParent(Project::class, $installation, $data['project_source_id'], 'project_source_id')->id,
            'work_item_id' => $this->resolveParent(WorkItem::class, $installation, $data['work_item_source_id'], 'work_item_source_id')->id,
            'is_active' => (bool) $data['is_active'],
            'run_requested' => (bool) ($data['run_requested'] ?? false),
            'pull_request_url' => $this->stripUrlCredentials($data['pull_request_url'] ?? null),
            'status_changed_at' => $data['status_changed_at'],
        ];
    }

    public function applied(Model $model, bool $created, ?string $previousStatus): void
    {
        /** @var Feature $model */
        if (! $created && $previousStatus !== null && $previousStatus !== $model->status->value) {
            WorkflowHistory::create([
                'installation_id' => $model->installation_id,
                'feature_id' => $model->id,
                'previous_status' => $previousStatus,
                'new_status' => $model->status->value,
                // The source reports when the Feature entered its current
                // status, so the transition time is authoritative here.
                'occurred_at' => $model->status_changed_at,
                'observed_at' => now(),
            ]);
        }
    }
}
