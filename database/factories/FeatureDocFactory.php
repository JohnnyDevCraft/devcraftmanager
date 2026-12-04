<?php

namespace Database\Factories;

use App\Models\Feature;
use App\Models\FeatureDoc;
use Database\Factories\Concerns\SynchronizedFactoryFields;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FeatureDoc>
 */
class FeatureDocFactory extends Factory
{
    use SynchronizedFactoryFields;

    public function definition(): array
    {
        $contents = '# Spec'.PHP_EOL.PHP_EOL.$this->faker->text(400);

        return [
            ...$this->synchronizedFields(),
            'feature_id' => Feature::factory(),
            'type' => 'Spec',
            'file_name' => null,
            'contents' => $contents,
            'content_hash' => hash('sha256', $contents),
            'content_size_bytes' => strlen($contents),
        ];
    }
}
