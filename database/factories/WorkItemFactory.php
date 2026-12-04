<?php

namespace Database\Factories;

use App\Models\WorkItem;
use Database\Factories\Concerns\SynchronizedFactoryFields;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WorkItem>
 */
class WorkItemFactory extends Factory
{
    use SynchronizedFactoryFields;

    public function definition(): array
    {
        return [
            ...$this->synchronizedFields(),
            'number' => $this->faker->unique()->numberBetween(1, 100000),
            'name' => $this->faker->sentence(4),
            'description' => $this->faker->paragraph(),
            'repo_steps' => null,
            'acceptance_criteria' => $this->faker->paragraph(),
            'system' => 'AdHoc',
            'external_id' => null,
            'external_url' => null,
            'date_created' => now(),
            'status' => 'Ready',
            'automation_level' => 'Gated',
        ];
    }

    public function blocked(): static
    {
        return $this->state(fn (): array => ['status' => 'Blocked']);
    }

    public function withError(): static
    {
        return $this->state(fn (): array => [
            'last_error' => 'Work Init failed: repository clone timed out.',
            'last_error_at' => now(),
        ]);
    }
}
