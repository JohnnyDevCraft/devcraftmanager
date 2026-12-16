<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One inventory entry: identity, revision, epoch and state only, never content.
 *
 * @property array{source_id: string, source_revision: int, source_epoch: string|null, state: string} $resource
 */
class SyncInventoryRecordResource extends JsonResource
{
    /**
     * @return array{source_id: string, source_revision: int, source_epoch: string|null, state: string}
     */
    public function toArray(Request $request): array
    {
        return [
            'source_id' => $this->resource['source_id'],
            'source_revision' => $this->resource['source_revision'],
            'source_epoch' => $this->resource['source_epoch'],
            'state' => $this->resource['state'],
        ];
    }
}
