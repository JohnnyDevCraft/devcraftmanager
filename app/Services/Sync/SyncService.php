<?php

namespace App\Services\Sync;

use App\Enums\SyncBatchStatus;
use App\Enums\SyncSessionStatus;
use App\Enums\SyncType;
use App\Enums\TombstoneOrigin;
use App\Exceptions\SyncConflictException;
use App\Exceptions\SyncEpochSupersededException;
use App\Models\Installation;
use App\Models\SyncBatch;
use App\Models\SyncCursor;
use App\Models\SyncSession;
use App\Models\SyncSessionRecord;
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

    public const string ABANDONED_SESSION_MESSAGE = 'Abandoned: no activity for 24 hours';

    public function __construct(
        protected SyncEpochLedger $epochs,
        protected SessionReconciler $reconciler,
    ) {}

    /**
     * Open a synchronization session. Re-sending the same client request id
     * returns the already-created session so interrupted services can resume.
     *
     * @throws SyncEpochSupersededException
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

        if ($this->epochs->isSuperseded($installation, $sourceEpoch)) {
            throw new SyncEpochSupersededException;
        }

        $this->closeAbandonedSessions($installation);
        $this->epochs->adoptIfFirst($installation, $sourceEpoch);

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

        if ($this->epochs->isSuperseded($installation, $session->source_epoch)) {
            throw new SyncEpochSupersededException;
        }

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
     * Close a session. Deletions are inferred only after a Full or
     * Reconciliation session that completed with every batch processed and
     * that the client declared complete (see SessionReconciler).
     */
    public function completeSession(SyncSession $session, ?SyncSessionStatus $reported = null, bool $coverageComplete = false): SyncSession
    {
        if ($session->isFinished()) {
            return $session;
        }

        $status = $reported ?? SyncSessionStatus::Completed;
        $installation = $session->installation;
        $session->forceFill(['coverage_complete' => $coverageComplete])->save();

        DB::transaction(function () use ($session, $status, $installation): void {
            if ($this->reconciler->mayInferDeletions($session, $status)) {
                $session->records_deleted += $this->reconciler->inferDeletions($session);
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

            $this->reconciler->forget($session);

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

        $this->reconciler->forget($session);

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
        $received = [];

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

            $received[] = ['sync_session_id' => $session->id, 'entity_type' => $entityType, 'source_id' => $sourceId];

            // Stale requests must not recreate deleted records. A source
            // tombstone wins at the same or a later revision; an inferred one
            // only at a later revision, so a resend repairs a false deletion.
            $tombstone = SyncTombstone::query()
                ->where('installation_id', $installation->id)
                ->where('entity_type', $entityType)
                ->where('source_id', $sourceId)
                ->where('source_epoch', $session->source_epoch)
                ->first();

            if ($tombstone !== null && $this->tombstoneBlocks($tombstone, $revision)) {
                continue;
            }

            $existing = $modelClass::query()
                ->withoutGlobalScopes()
                ->where('installation_id', $installation->id)
                ->where('source_id', $sourceId)
                ->first();

            if ($existing !== null && ! $existing->trashed() && $this->holdsRevision($existing, $session, $revision)) {
                // Unchanged or out-of-order record of the same epoch: nothing to do.
                continue;
            }

            $data = $applier->validate($record['data'] ?? []);
            $attributes = [
                ...$applier->attributes($data, $installation),
                'source_revision' => $revision,
                'source_epoch' => $session->source_epoch,
                'synced_at' => now(),
            ];

            if ($existing === null) {
                $reusable = $applier->findReusableRow($attributes, $installation);

                if ($reusable !== null && $this->holdsRevision($reusable, $session, $revision)) {
                    // A stale copy must not take the row back.
                    continue;
                }

                if ($reusable !== null) {
                    $existing = $reusable;
                    $attributes['source_id'] = $sourceId;
                }
            } else {
                $applier->guardUpdate($existing, $attributes);
            }

            if ($existing === null) {
                $model = $modelClass::create([
                    ...$attributes,
                    'installation_id' => $installation->id,
                    'source_id' => $sourceId,
                ]);

                $counts['created']++;
                $applier->applied($model, true, null);
                $this->clearInferredTombstone($tombstone);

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
            $this->clearInferredTombstone($tombstone);
        }

        foreach (array_chunk($received, 500) as $chunk) {
            SyncSessionRecord::query()->insertOrIgnore($chunk);
        }

        $this->advanceCursor($installation, $entityType, $session->source_epoch, $maxRevision);

        return $counts;
    }

    protected function tombstoneBlocks(SyncTombstone $tombstone, int $revision): bool
    {
        return $tombstone->origin === TombstoneOrigin::Source
            ? $tombstone->source_revision >= $revision
            : $tombstone->source_revision > $revision;
    }

    /**
     * A live record that passed an inferred tombstone proves the deletion was
     * wrong, so the tombstone goes.
     */
    protected function clearInferredTombstone(?SyncTombstone $tombstone): void
    {
        if ($tombstone?->origin === TombstoneOrigin::Inferred) {
            $tombstone->delete();
        }
    }

    /**
     * Whether a stored row already holds this revision or a newer one. Rows
     * from another epoch, or with no epoch, never do.
     */
    protected function holdsRevision(Model $row, SyncSession $session, int $revision): bool
    {
        return $row->getAttribute('source_epoch') === $session->source_epoch
            && (int) $row->getAttribute('source_revision') >= $revision;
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
        $existing = $modelClass::query()
            ->where('installation_id', $installation->id)
            ->where('source_id', $sourceId)
            ->first();

        // A deletion older than the live row (same epoch) changes nothing.
        if ($existing !== null && $this->holdsRevision($existing, $session, $revision + 1)) {
            return 0;
        }

        $this->recordSourceTombstone($session, $installation, $entityType, $sourceId, $revision, $record);

        if ($existing === null) {
            return 0;
        }

        $existing->forceFill([
            'source_revision' => $revision,
            'source_epoch' => $session->source_epoch,
            'synced_at' => now(),
        ])->save();
        $existing->delete();

        return 1;
    }

    /**
     * Store a source tombstone without ever lowering an existing tombstone's
     * revision.
     *
     * @param  array<string, mixed>  $record
     */
    protected function recordSourceTombstone(
        SyncSession $session,
        Installation $installation,
        string $entityType,
        string $sourceId,
        int $revision,
        array $record,
    ): void {
        $tombstone = SyncTombstone::query()->firstOrNew([
            'installation_id' => $installation->id,
            'entity_type' => $entityType,
            'source_id' => $sourceId,
            'source_epoch' => $session->source_epoch,
        ]);

        if ($tombstone->exists && $tombstone->source_revision > $revision) {
            return;
        }

        $tombstone->forceFill([
            'source_revision' => $revision,
            'origin' => TombstoneOrigin::Source,
            'source_deleted_at' => isset($record['deleted_at']) ? now()->parse($record['deleted_at']) : null,
            'received_at' => now(),
        ])->save();
    }

    /**
     * Verify the entity cursor matches the session's source epoch. A new
     * epoch is only adopted by an authoritative snapshot; incremental
     * requests against a different epoch are rejected so the service knows
     * to run a full synchronization first.
     */
    protected function ensureCursorEpoch(Installation $installation, string $entityType, SyncSession $session): void
    {
        if ($session->sync_type->isAuthoritativeSnapshot()) {
            $this->epochs->adopt($installation, $session->source_epoch);
        }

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

    /**
     * Close the installation's unfinished sessions that have had no activity
     * for the configured time, and drop their membership. This is
     * housekeeping, not a sync result, so the installation's health is not
     * changed. Active sessions are never touched.
     */
    protected function closeAbandonedSessions(Installation $installation): void
    {
        $cutoff = now()->subHours((int) config('devcraft.sync.abandoned_session_hours'));

        SyncSession::query()
            ->where('installation_id', $installation->id)
            ->whereIn('status', [SyncSessionStatus::Started, SyncSessionStatus::Processing])
            ->withMax('batches', 'received_at')
            ->get()
            ->filter(fn (SyncSession $session): bool => now()->parse($session->getAttribute('batches_max_received_at') ?? $session->started_at)->lt($cutoff))
            ->each(function (SyncSession $session): void {
                $session->forceFill([
                    'status' => SyncSessionStatus::Failed,
                    'completed_at' => now(),
                    'error_message' => self::ABANDONED_SESSION_MESSAGE,
                ])->save();

                $this->reconciler->forget($session);
            });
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
