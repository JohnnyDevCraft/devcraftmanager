<?php

namespace Database\Factories;

use App\Models\Project;
use Database\Factories\Concerns\SynchronizedFactoryFields;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Project>
 */
class ProjectFactory extends Factory
{
    use SynchronizedFactoryFields;

    public function definition(): array
    {
        return [
            ...$this->synchronizedFields(),
            'name' => $this->faker->words(3, true),
            'description' => $this->faker->paragraph(),
            'remote_repo_url' => 'https://github.com/example/'.$this->faker->slug(2),
            'architecture' => '# Architecture'.PHP_EOL.PHP_EOL.$this->faker->paragraph(),
            'discovery' => '# Discovery'.PHP_EOL.PHP_EOL.$this->faker->paragraph(),
            'theme' => null,
            'design' => null,
            'standards' => '# Standards'.PHP_EOL.PHP_EOL.$this->faker->paragraph(),
            'model' => null,
            'governance' => null,
        ];
    }

    /**
     * A project that exists only on its installation, with no remote URL.
     */
    public function localOnly(): static
    {
        return $this->state(fn (): array => ['remote_repo_url' => null]);
    }
}
