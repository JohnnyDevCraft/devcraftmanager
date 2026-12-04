<?php

namespace App\Services\Sync\Appliers;

use App\Enums\AutomationLevel;
use App\Enums\WorkItemStatus;
use App\Enums\WorkItemSystem;
use App\Models\Installation;
use App\Models\WorkflowHistory;
use App\Models\WorkItem;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

class WorkItemApplier extends EntityApplier
{
    public function modelClass(): string
    {
        return WorkItem::class;
    }

    public function rules(): array
    {
        return [
            'number' => ['required', 'integer'],
            'name' => ['required', 'string', 'max:400'],
            'description' => ['nullable', 'string'],
            'repo_steps' => ['nullable', 'string'],
            'acceptance_criteria' => ['nullable', 'string'],
            'system' => ['sometimes', Rule::enum(WorkItemSystem::class)],
            'external_id' => ['nullable', 'string', 'max:255'],
            'external_url' => ['nullable', 'string', 'max:2048'],
            'date_created' => ['required', 'date'],
            'status' => ['required', Rule::enum(WorkItemStatus::class)],
            'date_completed' => ['nullable', 'date'],
            'automation_level' => ['sometimes', Rule::enum(AutomationLevel::class)],
            'last_error' => ['nullable', 'string'],
            'last_error_at' => ['nullable', 'date'],
            'last_error_dismissed_at' => ['nullable', 'date'],
        ];
    }

    public function attributes(array $data, Installation $installation): array
    {
        return [
            'number' => (int) $data['number'],
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'repo_steps' => $data['repo_steps'] ?? null,
            'acceptance_criteria' => $data['acceptance_criteria'] ?? null,
            'system' => $data['system'] ?? WorkItemSystem::AdHoc->value,
            'external_id' => $data['external_id'] ?? null,
            'external_url' => $this->stripUrlCredentials($data['external_url'] ?? null),
            'date_created' => $data['date_created'],
            'status' => $data['status'],
            'date_completed' => $data['date_completed'] ?? null,
            'automation_level' => $data['automation_level'] ?? AutomationLevel::None->value,
            'last_error' => $data['last_error'] ?? null,
            'last_error_at' => $data['last_error_at'] ?? null,
            'last_error_dismissed_at' => $data['last_error_dismissed_at'] ?? null,
        ];
    }

    public function applied(Model $model, bool $created, ?string $previousStatus): void
    {
        /** @var WorkItem $model */
        if (! $created && $previousStatus !== null && $previousStatus !== $model->status->value) {
            WorkflowHistory::create([
                'installation_id' => $model->installation_id,
                'work_item_id' => $model->id,
                'previous_status' => $previousStatus,
                'new_status' => $model->status->value,
                'occurred_at' => null,
                'observed_at' => now(),
            ]);
        }
    }
}
