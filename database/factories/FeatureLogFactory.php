<?php

namespace Database\Factories;

use App\Models\Feature;
use App\Models\FeatureLog;
use Database\Factories\Concerns\SynchronizedFactoryFields;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FeatureLog>
 */
class FeatureLogFactory extends Factory
{
    use SynchronizedFactoryFields;

    public function definition(): array
    {
        return [
            ...$this->synchronizedFields(),
            'feature_id' => Feature::factory(),
            'type' => 'Comment',
            'status' => 'Discovery',
            'content' => $this->faker->sentence(),
            'log_date' => now(),
            'author_name' => null,
            'author_type' => null,
        ];
    }

    public function blockLog(): static
    {
        return $this->state(fn (): array => [
            'type' => 'Block',
            'status' => 'Blocked',
            'content' => 'Blocked: clarification needed from the operator.',
        ]);
    }
}
