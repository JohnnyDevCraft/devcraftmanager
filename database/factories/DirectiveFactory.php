<?php

namespace Database\Factories;

use App\Models\Directive;
use App\Models\Installation;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Directive>
 */
class DirectiveFactory extends Factory
{
    public function definition(): array
    {
        return [
            'installation_id' => Installation::factory(),
            'issued_by_user_id' => User::factory(),
            'type' => 'ProvideInstructions',
            'source' => 'Web',
            'status' => 'Pending',
            'instructions' => $this->faker->sentence(),
            'idempotency_key' => (string) Str::uuid(),
            'available_at' => now(),
        ];
    }
}
