<?php

namespace App\Services\Sync;

use App\Exceptions\SyncRecordRejectedException;
use App\Models\Installation;
use App\Models\SyncRejection;

/**
 * Keeps one open rejection per installation, entity type and source id until
 * the record is accepted or deleted by the source.
 */
class SyncRejections
{
    /**
     * Remember a rejection. Called after the batch transaction rolled back,
     * so the row survives.
     */
    public function record(Installation $installation, SyncRecordRejectedException $exception): void
    {
        if ($exception->entityType === null || $exception->sourceId === null) {
            return;
        }

        $rejection = SyncRejection::query()->firstOrNew([
            'installation_id' => $installation->id,
            'entity_type' => $exception->entityType,
            'source_id' => $exception->sourceId,
        ]);

        $reopened = ! $rejection->exists || $rejection->resolved_at !== null;

        $rejection->forceFill([
            'first_seen_at' => $reopened ? now() : $rejection->first_seen_at,
            'reason_code' => $exception->reason,
            'message' => collect($exception->errors())->flatten()->implode(' '),
            'parent_entity_type' => $exception->parentEntityType,
            'parent_source_id' => $exception->parentSourceId,
            'last_seen_at' => now(),
            'resolved_at' => null,
        ])->save();
    }

    /**
     * Close the open rejections of records that were accepted, were already
     * held at that or a newer revision, or were deleted by the source.
     *
     * @param  list<string>  $sourceIds
     */
    public function resolve(Installation $installation, string $entityType, array $sourceIds): void
    {
        foreach (array_chunk(array_values(array_unique($sourceIds)), 500) as $chunk) {
            SyncRejection::query()
                ->where('installation_id', $installation->id)
                ->where('entity_type', $entityType)
                ->whereIn('source_id', $chunk)
                ->open()
                ->update(['resolved_at' => now()]);
        }
    }
}
