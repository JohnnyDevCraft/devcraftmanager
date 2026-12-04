<?php

namespace Database\Factories;

use App\Models\Project;
use App\Models\Repo;
use Database\Factories\Concerns\SynchronizedFactoryFields;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Repo>
 */
class RepoFactory extends Factory
{
    use SynchronizedFactoryFields;

    public function definition(): array
    {
        return [
            ...$this->synchronizedFields(),
            'project_id' => Project::factory(),
            'repo_group_id' => null,
            'folder_name' => $this->faker->slug(2),
            'missing' => false,
            'cleanup_status' => 'None',
        ];
    }

    public function failedCleanup(): static
    {
        return $this->state(fn (): array => [
            'cleanup_status' => 'Failed',
            'cleanup_error' => 'Branch main has unexpected local changes.',
            'cleanup_at' => now(),
        ]);
    }
}
