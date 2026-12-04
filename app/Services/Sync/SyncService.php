<?php

namespace App\Services\Sync;

use App\Enums\SyncBatchStatus;
use App\Enums\SyncSessionStatus;
use App\Enums\SyncType;
use App\Exceptions\SyncConflictException;
use App\Models\Installation;
use App\Models\SyncBatch;
use App\Models\SyncCursor;
use App\Models\SyncSession;
use App\Models\SyncTombstone;
use App\Services\Sync\Appliers\EntityApplier;
use App\Services\Sync\Appliers\FeatureApplier;
use App\Services\Sync\Appliers\FeatureDocApplier;
use App\Services\Sync\Appliers\FeatureLogApplier;
use App\Services\Sync\Appliers\ProjectApplier;
use App\Services\Sync\Appliers\RepoApplier;
use App\Services\Sync\Appliers\RepoGroupApplier;
use App\Services\Sync\Appliers\WorkItemApplier;
use App\Services\Sync\Appliers\WorkItemProjectApplier;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SyncService
{
    /**
     * Synchronizable entity types in dependency order.
     *
     * @var array<string, class-string<EntityApplier>>
     */
    public const array ENTITY_APPLIERS = [
        'projects' => ProjectApplier::class,
        'repo_groups' => RepoGroupApplier::class,
        'repos' => RepoApplier::class,
        'work_items' => WorkItemApplier::class,
        'work_item_projects' => WorkItemProjectApplier::class,
        'features' => FeatureApplier::class,
        'feature_docs' => FeatureDocApplier::class,
        'feature_logs' => FeatureLogApplier::class,
    ];

    /**
     * Open a synchronization session. Re-sending the same client request id
     * returns the already-created session so interrupted services can resume.
     */
    public function startSession(
        Installation $installation,
        string $clientRequestId,
        SyncType $type,
        string $sourceEpoch,
    ): SyncSession {
        $existing = SyncSession::query()
            ->where('installation_id', $installation->id)
            ->where('client_request_id', $clientRequestId)
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        return SyncSession::create([
            'installation_id' => $installation->id,
            'client_request_id' => $clientRequestId,
            'sync_type' => $type,
            'status' => SyncSessionStatus::Started,
            'source_epoch' => $sourceEpoch,
            'started_at' => now(),
        ]);
    }

    /**
     * Apply one batch of records. Batches are idempotent: re-sending the same
     * batch number with the same payload hash is acknowledged without being
     * reprocessed, while a conflicting payload for an existing batch number
     * is rejected.
     *
     * @param  array<int, array<string, mixed>>  $records
     *
     * @throws SyncConflictException
     * @throws ValidationException
     */
    public function applyBatch(
        SyncSession $session,
        int $batchNumber,
        string $entityType,
        string $payloadHash,
        array $records,
    ): SyncBatch {
        if ($session->isFinished()) {
            throw new SyncConflictException('The synchronization session has already finished.');
        }

        if (! array_key_exists($entityType, self::ENTITY_APPLIERS)) {
            throw ValidationException::withMessages([
                'entity_type' => "Unknown entity type [{$entityType}].",
            ]);
        }

        $maxRecords = (int) config('devcraft.sync.max_batch_records');

        if (count($records) > $maxRecords) {
            throw ValidationException::withMessages([
                'records' => "Batches are limited to {$maxRecords} records.",
            ]);
        }

        $existing = SyncBatch::query()
            ->where('sync_session_id', $session->id)
            ->where('batch_number', $batchNumber)
            ->first();

        if ($existing !== null) {
            if (! hash_equals($existing->payload_hash, $payloadHash)) {
                throw new SyncConflictException(
                    "Batch {$batchNumber} was already received with different content."
                );
            }

            return $existing;
        }

        $installation = $session->installation;
        $this->ensureCursorEpoch($installation, $entityType, $session);

        $batch = SyncBatch::create([
            'sync_session_id' => $session->id,
            'batch_number' => $batchNumber,
            'entity_type' => $entityType,
            'payload_hash' => $payloadHash,
            'record_count' => count($records),
            'first_revision' => collect($records)->min('source_revision'),
            'last_revision' => collect($records)->max('source_revision'),
            'status' => SyncBatchStatus::Received,
            'received_at' => now(),
        ]);

        /** @var EntityApplier $applier */
        $applier = app(self::ENTITY_APPLIERS[$entityType]);

        try {
            $counts = DB::transaction(fn (): array => $this->applyRecords($session, $installation, $entityType, $applier, $records));
        } catch (ValidationException $exception) {
            $batch->forceFill([
                'status' => SyncBatchStatus::Failed,
                'processed_at' => now(),
                'error_message' => collect($exception->errors())->flatten()->implode(' '),
            ])->save();

            throw $exception;
        }

        $batch->forceFill(['status' => SyncBatchStatus::Processed, 'processed_at' => now()])->save();

        $session->forceFill([
            'status' => SyncSessionStatus::Processing,
            'records_received' => $session->records_received + count($records),
            'records_created' => $session->records_created + $counts['created'],
            'records_updated' => $session->records_updated + $counts['updated'],
            'records_deleted' => $session->records_deleted + $counts['deleted'],
        ])->save();

        return $batch;
    }

    /**
     * Close a session. After a complete authoritative snapshot (Full or
     * Reconciliation), records that were not part of the snapshot are
     * tombstoned and removed.
     */
    public function completeSession(SyncSession $session, ?SyncSessionStatus $reported = null): SyncSession
    {
        if ($session->isFinished()) {
            return $session;
        }

        $status = $reported ?? SyncSessionStatus::Completed;
        $installation = $session->installation;

        DB::transaction(function () use ($session, $status, $installation): void {
            if ($status === SyncSessionStatus::Completed && $session->sync_type->isAuthoritativeSnapshot()) {
                $this->reconcileDeletions($session);
            }

            $syncedTypes = $session->batches()->pluck('entity_type')->unique();

            foreach ($syncedTypes as $entityType) {
                $cursor = $this->cursorFor($installation, $entityType, $session->source_epoch);

                $cursor->forceFill($session->sync_type->isAuthoritativeSnapshot()
                    ? ['last_full_sync_at' => now()]
                    : ['last_incremental_sync_at' => now()])->save();
            }

            $session->forceFill([
                'status' => $status,
                'completed_at' => now(),
            ])->save();

            if ($status === SyncSessionStatus::Completed || $status === SyncSessionStatus::Partial) {
                $installation->forceFill(['last_successful_sync_at' => now(), 'last_sync_error' => null])->save();
            } else {
                $installation->forceFill(['last_failed_sync_at' => now(), 'last_sync_error' => $session->error_message])->save();
            }
        });

        return $session->refresh();
    }

    public function failSession(SyncSession $session, string $message): SyncSession
    {
        $session->forceFill([
            'status' => SyncSessionStatus::Failed,
            'completed_at' => now(),
            'error_message' => $message,
        ])->save();

        $session->installation->forceFill([
            'last_failed_sync_at' => now(),
            'last_sync_error' => $message,
        ])->save();

        return $session;
    }

    /**
     * Apply a set of records for one entity type.
     *
     * @param  array<int, array<string, mixed>>  $records
     * @return array{created: int, updated: int, deleted: int}
     */
    protected function applyRecords(
        SyncSession $session,
        Installation $installation,
        string $entityType,
        EntityApplier $applier,
        array $records,
    ): array {
        $counts = ['created' => 0, 'updated' => 0, 'deleted' => 0];
        $modelClass = $applier->modelClass();
        $maxRevision = 0;

        foreach ($records as $index => $record) {
            $sourceId = $record['source_id'] ?? null;
            $revision = $record['source_revision'] ?? null;

            if (! is_string($sourceId) || ! preg_match('/^[0-9a-f-]{36}$/i', $sourceId) || ! is_numeric($revision)) {
                throw ValidationException::withMessages([
                    "records.{$index}" => 'Each record requires a source_id (GUID) and numeric source_revision.',
                ]);
            }

            $revision = (int) $revision;
            $maxRevision = max($maxRevision, $revision);

            if (($record['deleted'] ?? false) === true) {
                $counts['deleted'] += $this->applyDeletion($session, $installation, $entityType, $modelClass, $sourceId, $revision, $record);

                continue;
            }

            // A tombstone at the same or later revision wins: stale requests
            // must not recreate deleted records.
            $tombstone = SyncTombstone::query()
                ->where('installation_id', $installation->id)
                ->where('entity_type', $entityType)
                ->where('source_id', $sourceId)
                ->where('source_epoch', $session->source_epoch)
                ->first();

            if ($tombstone !== null && $tombstone->source_revision >= $revision) {
                continue;
            }

            $existing = $modelClass::query()
                ->withoutGlobalScopes()
                ->where('installation_id', $installation->id)
                ->where('source_id', $sourceId)
                ->first();

            if ($existing !== null && (int) $existing->getAttribute('source_revision') >= $revision && ! $existing->trashed()) {
                // Unchanged or out-of-order record: nothing to do.
                continue;
            }

            $data = $applier->validate($record['data'] ?? []);
            $attributes = [
                ...$applier->attributes($data, $installation),
                'source_revision' => $revision,
                'synced_at' => now(),
            ];

            if ($existing === null) {
                $model = $modelClass::create([
                    ...$attributes,
                    'installation_id' => $installation->id,
                    'source_id' => $sourceId,
                ]);

                $counts['created']++;
                $applier->applied($model, true, null);

                continue;
            }

            $previousStatus = $existing->getAttribute('status');
            $previousStatus = $previousStatus instanceof \BackedEnum ? $previousStatus->value : $previousStatus;

            if ($existing->trashed()) {
                $existing->restore();
            }

            $existing->forceFill($attributes)->save();
            $counts['updated']++;
            $applier->applied($existing, false, is_string($previousStatus) ? $previousStatus : null);
        }

        $this->advanceCursor($installation, $entityType, $session->source_epoch, $maxRevision);

        return $counts;
    }

    /**
     * @param  class-string<Model>  $modelClass
     * @param  array<string, mixed>  $record
     */
    protected function applyDeletion(
        SyncSession $session,
        Installation $installation,
        string $entityType,
        string $modelClass,
        string $sourceId,
        int $revision,
        array $record,
    ): int {
        SyncTombstone::query()->upsert([
            [
                'id' => (string) Str::uuid(),
                'installation_id' => $installation->id,
                'entity_type' => $entityType,
                'source_id' => $sourceId,
                'source_epoch' => $session->source_epoch,
                'source_revision' => $revision,
                'source_deleted_at' => isset($record['deleted_at']) ? now()->parse($record['deleted_at']) : null,
                'received_at' => now(),
            ],
        ], ['installation_id', 'entity_type', 'source_id', 'source_epoch'], ['source_revision', 'source_deleted_at', 'received_at']);

        $existing = $modelClass::query()
            ->where('installation_id', $installation->id)
            ->where('source_id', $sourceId)
            ->first();

        if ($existing === null) {
            return 0;
        }

        $existing->forceFill(['source_revision' => $revision, 'synced_at' => now()])->save();
        $existing->delete();

        return 1;
    }

    /**
     * After a complete authoritative snapshot, soft delete records of the
     * synchronized entity types that the snapshot did not mention.
     */
    protected function reconcileDeletions(SyncSession $session): void
    {
        $installation = $session->installation;
        $syncedTypes = $session->batches()
            ->where('status', SyncBatchStatus::Processed)
            ->pluck('entity_type')
            ->unique();

        foreach ($syncedTypes as $entityType) {
            $modelClass = (app(self::ENTITY_APPLIERS[$entityType]))->modelClass();

            $stale = $modelClass::query()
                ->where('installation_id', $installation->id)
                ->where('synced_at', '<', $session->started_at)
                ->get();

            foreach ($stale as $model) {
                SyncTombstone::query()->upsert([
                    [
                        'id' => (string) Str::uuid(),
                        'installation_id' => $installation->id,
                        'entity_type' => $entityType,
                        'source_id' => $model->getAttribute('source_id'),
                        'source_epoch' => $session->source_epoch,
                        'source_revision' => (int) $model->getAttribute('source_revision'),
                        'source_deleted_at' => null,
                        'received_at' => now(),
                    ],
                ], ['installation_id', 'entity_type', 'source_id', 'source_epoch'], ['source_revision', 'received_at']);

                $model->delete();
                $session->records_deleted++;
            }
        }

        $session->save();
    }

    /**
     * Verify the entity cursor matches the session's source epoch. A new
     * epoch is only adopted by an authoritative snapshot; incremental
     * requests against a different epoch are rejected so the service knows
     * to run a full synchronization first.
     */
    protected function ensureCursorEpoch(Installation $installation, string $entityType, SyncSession $session): void
    {
        $cursor = SyncCursor::query()
            ->where('installation_id', $installation->id)
            ->where('entity_type', $entityType)
            ->first();

        if ($cursor === null) {
            return;
        }

        if ($cursor->source_epoch === $session->source_epoch) {
            return;
        }

        if ($session->sync_type->isAuthoritativeSnapshot()) {
            $cursor->forceFill([
                'source_epoch' => $session->source_epoch,
                'last_applied_revision' => 0,
            ])->save();

            return;
        }

        throw new SyncConflictException(
            "Source epoch changed for [{$entityType}]; a full synchronization is required."
        );
    }

    protected function cursorFor(Installation $installation, string $entityType, string $sourceEpoch): SyncCursor
    {
        return SyncCursor::query()->firstOrCreate(
            ['installation_id' => $installation->id, 'entity_type' => $entityType],
            ['source_epoch' => $sourceEpoch, 'last_applied_revision' => 0],
        );
    }

    protected function advanceCursor(Installation $installation, string $entityType, string $sourceEpoch, int $maxRevision): void
    {
        $cursor = $this->cursorFor($installation, $entityType, $sourceEpoch);

        if ($maxRevision > $cursor->last_applied_revision) {
            $cursor->forceFill(['last_applied_revision' => $maxRevision])->save();
        }
    }
}
