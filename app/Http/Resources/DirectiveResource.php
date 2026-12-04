<?php

namespace App\Http\Resources;

use App\Models\Directive;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Directive
 */
class DirectiveResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type->value,
            'source' => $this->source->value,
            'status' => $this->status->value,
            'work_item_source_id' => $this->whenLoaded('workItem', fn () => $this->workItem?->source_id),
            'feature_source_id' => $this->whenLoaded('feature', fn () => $this->feature?->source_id),
            'instructions' => $this->instructions,
            'target_status' => $this->target_status,
            'expected_status' => $this->expected_status,
            'expected_source_revision' => $this->expected_source_revision,
            'payload' => $this->payload,
            'idempotency_key' => $this->idempotency_key,
            'available_at' => $this->available_at?->toIso8601String(),
            'expires_at' => $this->expires_at?->toIso8601String(),
            'acknowledged_at' => $this->acknowledged_at?->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
            'last_error' => $this->last_error,
            'result' => $this->result,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
