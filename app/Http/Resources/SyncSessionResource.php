<?php

namespace App\Http\Resources;

use App\Models\SyncSession;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin SyncSession
 */
class SyncSessionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'client_request_id' => $this->client_request_id,
            'sync_type' => $this->sync_type->value,
            'status' => $this->status->value,
            'source_epoch' => $this->source_epoch,
            'records_received' => $this->records_received,
            'records_created' => $this->records_created,
            'records_updated' => $this->records_updated,
            'records_deleted' => $this->records_deleted,
            'started_at' => $this->started_at?->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
            'error_message' => $this->error_message,
        ];
    }
}
