<?php

namespace App\Http\Resources;

use App\Models\SyncCursor;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin SyncCursor
 */
class SyncCursorResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'entity_type' => $this->entity_type,
            'source_epoch' => $this->source_epoch,
            'last_applied_revision' => $this->last_applied_revision,
            'last_full_sync_at' => $this->last_full_sync_at?->toIso8601String(),
            'last_incremental_sync_at' => $this->last_incremental_sync_at?->toIso8601String(),
        ];
    }
}
