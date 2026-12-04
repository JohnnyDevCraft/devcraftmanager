<?php

namespace Database\Factories;

use App\Models\Feature;
use App\Models\Project;
use App\Models\WorkItem;
use Database\Factories\Concerns\SynchronizedFactoryFields;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Feature>
 */
class FeatureFactory extends Factory
{
    use SynchronizedFactoryFields;

    public function definition(): array
    {
        return [
            ...$this->synchronizedFields(),
            'name' => $this->faker->sentence(3),
            'description' => $this->faker->paragraph(),
            'start_date' => now()->subDay(),
            'status' => 'Discovery',
            'branch' => null,
            'repo_id' => null,
            'project_id' => Project::factory(),
            'work_item_id' => WorkItem::factory(),
            'is_active' => true,
            'run_requested' => false,
            'status_changed_at' => now()->subHours(2),
        ];
    }

    public function blocked(): static
    {
        return $this->state(fn (): array => ['status' => 'Blocked']);
    }

    public function implementation(): static
    {
        return $this->state(fn (): array => ['status' => 'Implementation']);
    }
}
