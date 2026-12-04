<?php

namespace App\Http\Resources;

use App\Models\Installation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Installation
 */
class InstallationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'installation_key' => $this->installation_key,
            'name' => $this->name,
            'hostname' => $this->hostname,
            'description' => $this->description,
            'operating_system' => $this->operating_system,
            'devcraft_version' => $this->devcraft_version,
            'service_version' => $this->service_version,
            'source_schema_version' => $this->source_schema_version,
            'protocol_version' => $this->protocol_version,
            'sync_interval_seconds' => $this->sync_interval_seconds,
            'status' => $this->status()->value,
            'is_enabled' => $this->is_enabled,
            'remote_directives_enabled' => $this->remote_directives_enabled,
            'registered_at' => $this->registered_at?->toIso8601String(),
            'last_heartbeat_at' => $this->last_heartbeat_at?->toIso8601String(),
            'last_successful_sync_at' => $this->last_successful_sync_at?->toIso8601String(),
        ];
    }
}
