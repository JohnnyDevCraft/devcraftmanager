<?php

namespace Database\Factories;

use App\Enums\SyncRejectionReason;
use App\Models\Installation;
use App\Models\SyncRejection;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<SyncRejection>
 */
class SyncRejectionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'installation_id' => Installation::factory(),
            'entity_type' => 'repos',
            'source_id' => (string) Str::uuid(),
            'reason_code' => SyncRejectionReason::InvalidRecord,
            'message' => 'The folder name field is required.',
            'first_seen_at' => now(),
            'last_seen_at' => now(),
        ];
    }

    public function missingParent(string $parentEntityType = 'projects', ?string $parentSourceId = null): static
    {
        return $this->state(fn (): array => [
            'reason_code' => SyncRejectionReason::MissingParent,
            'message' => "Referenced {$parentEntityType} record has not been synchronized.",
            'parent_entity_type' => $parentEntityType,
            'parent_source_id' => $parentSourceId ?? (string) Str::uuid(),
        ]);
    }

    public function resolved(): static
    {
        return $this->state(fn (): array => ['resolved_at' => now()]);
    }
}
