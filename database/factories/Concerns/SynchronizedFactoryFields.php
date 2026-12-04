<?php

namespace Database\Factories\Concerns;

use App\Models\Installation;
use Illuminate\Support\Str;

trait SynchronizedFactoryFields
{
    /**
     * The common fields shared by every synchronized entity.
     *
     * @return array<string, mixed>
     */
    protected function synchronizedFields(): array
    {
        return [
            'installation_id' => Installation::factory(),
            'source_id' => (string) Str::uuid(),
            'source_revision' => 1,
            'synced_at' => now(),
        ];
    }
}
