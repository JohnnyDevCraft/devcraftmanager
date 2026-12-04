<?php

namespace Database\Factories;

use App\Models\RepoGroup;
use Database\Factories\Concerns\SynchronizedFactoryFields;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RepoGroup>
 */
class RepoGroupFactory extends Factory
{
    use SynchronizedFactoryFields;

    public function definition(): array
    {
        return [
            ...$this->synchronizedFields(),
            'name' => 'Group '.$this->faker->unique()->numberBetween(1, 999),
            'path' => '/Users/dev/repos/group-'.$this->faker->unique()->numberBetween(1, 999),
            'for_prs' => false,
            'sort_order' => $this->faker->numberBetween(0, 10),
        ];
    }
}
