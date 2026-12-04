<?php

namespace Database\Factories;

use App\Models\Installation;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Installation>
 */
class InstallationFactory extends Factory
{
    public function definition(): array
    {
        return [
            'owner_user_id' => User::factory(),
            'installation_key' => (string) Str::uuid(),
            'name' => $this->faker->company().' DevCraft',
            'hostname' => $this->faker->domainWord().'.local',
            'description' => $this->faker->sentence(),
            'operating_system' => 'macOS',
            'devcraft_version' => '1.4.0',
            'service_version' => '1.4.0',
            'source_schema_version' => 7,
            'protocol_version' => '1',
            'sync_interval_seconds' => 60,
            'registered_at' => now(),
            'is_enabled' => true,
            'remote_directives_enabled' => true,
        ];
    }

    public function online(): static
    {
        return $this->state(fn (): array => [
            'last_heartbeat_at' => now(),
            'last_successful_sync_at' => now(),
        ]);
    }

    public function offline(): static
    {
        return $this->state(fn (): array => [
            'last_heartbeat_at' => now()->subDay(),
            'last_successful_sync_at' => now()->subDay(),
        ]);
    }

    public function disconnected(): static
    {
        return $this->state(fn (): array => [
            'disconnected_at' => now(),
            'is_enabled' => false,
        ]);
    }
}
