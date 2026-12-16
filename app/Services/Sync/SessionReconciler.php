<?php

namespace App\Services\Sync;

use App\Enums\SyncBatchStatus;
use App\Enums\SyncSessionStatus;
use App\Enums\TombstoneOrigin;
use App\Models\SyncSession;
use App\Models\SyncTombstone;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Str;

/**
 * Infers deletions after an authoritative session, from the session's
 * membership rather than from timestamps.
 */
class SessionReconciler
{
    /**
     * A deletion may be inferred only when the session is Full or
     * Reconciliation, completed as Completed with every batch Processed, and
     * the client declared that it sent every record it still has.
     */
    public function mayInferDeletions(SyncSession $session, SyncSessionStatus $effectiveStatus): bool
    {
        return $session->sync_type->isAuthoritativeSnapshot()
            && $effectiveStatus === SyncSessionStatus::Completed
            && $session->coverage_complete
            && ! $session->batches()->where('status', '!=', SyncBatchStatus::Processed)->exists();
    }

    /**
     * Soft delete live rows, of the entity types the session sent, whose
     * source ids the session did not receive. A row written at or after the
     * session started was written by a concurrent session and is kept: a
     * timestamp can protect a row, never condemn it.
     *
     * @return int the number of rows deleted
     */
    public function inferDeletions(SyncSession $session): int
    {
        $deleted = 0;
        $entityTypes = $session->batches()
            ->where('status', SyncBatchStatus::Processed)
            ->distinct()
            ->pluck('entity_type');

        foreach ($entityTypes as $entityType) {
            /** @var class-string<Model> $modelClass */
            $modelClass = app(SyncService::ENTITY_APPLIERS[$entityType])->modelClass();

            $modelClass::query()
                ->where('installation_id', $session->installation_id)
                ->where('synced_at', '<', $session->started_at)
                ->whereNotExists(fn (QueryBuilder $query) => $query
                    ->from('sync_session_records')
                    ->where('sync_session_records.sync_session_id', $session->id)
                    ->where('sync_session_records.entity_type', $entityType)
                    ->whereColumn('sync_session_records.source_id', (new $modelClass)->qualifyColumn('source_id')))
                ->lazyById()
                ->each(function (Model $model) use ($session, $entityType, &$deleted): void {
                    $this->tombstone($session, $entityType, $model);
                    $model->delete();
                    $deleted++;
                });
        }

        return $deleted;
    }

    /**
     * Remove a finished session's membership.
     */
    public function forget(SyncSession $session): void
    {
        $session->records()->delete();
    }

    protected function tombstone(SyncSession $session, string $entityType, Model $model): void
    {
        // A row from another epoch gets revision 0 so any resend restores it.
        $revision = $model->getAttribute('source_epoch') === $session->source_epoch
            ? (int) $model->getAttribute('source_revision')
            : 0;

        SyncTombstone::query()->upsert([[
            'id' => (string) Str::uuid(),
            'installation_id' => $session->installation_id,
            'entity_type' => $entityType,
            'source_id' => $model->getAttribute('source_id'),
            'source_epoch' => $session->source_epoch,
            'source_revision' => $revision,
            'origin' => TombstoneOrigin::Inferred->value,
            'source_deleted_at' => null,
            'received_at' => now(),
        ]], ['installation_id', 'entity_type', 'source_id', 'source_epoch'], ['source_revision', 'origin', 'source_deleted_at', 'received_at']);
    }
}
