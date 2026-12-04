<?php

namespace Database\Factories;

use App\Models\Project;
use App\Models\WorkItem;
use App\Models\WorkItemProject;
use Database\Factories\Concerns\SynchronizedFactoryFields;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WorkItemProject>
 */
class WorkItemProjectFactory extends Factory
{
    use SynchronizedFactoryFields;

    public function definition(): array
    {
        return [
            ...$this->synchronizedFields(),
            'work_item_id' => WorkItem::factory(),
            'project_id' => Project::factory(),
            'writes' => true,
            'added_by' => 'Operator',
            'changed_by_agent' => false,
        ];
    }

    public function referenceOnly(): static
    {
        return $this->state(fn (): array => ['writes' => false]);
    }
}
