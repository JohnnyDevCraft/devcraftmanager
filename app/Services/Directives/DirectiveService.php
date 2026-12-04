<?php

namespace App\Services\Directives;

use App\Enums\ActorType;
use App\Enums\DirectiveSource;
use App\Enums\DirectiveStatus;
use App\Enums\DirectiveType;
use App\Enums\FeatureStatus;
use App\Models\Directive;
use App\Models\DirectiveEvent;
use App\Models\Feature;
use App\Models\Installation;
use App\Models\User;
use App\Models\WorkItem;
use App\Services\AuditLogger;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class DirectiveService
{
    public function __construct(protected AuditLogger $audit) {}

    /**
     * Queue a directive for a DevCraft installation. Every write operation in
     * Manager (web, MCP or API) funnels through this method, so validation,
     * idempotency, staleness rejection and auditing behave identically.
     *
     * @param  array{
     *     work_item?: WorkItem|null,
     *     feature?: Feature|null,
     *     instructions?: string|null,
     *     target_status?: string|null,
     *     expected_status?: string|null,
     *     expected_source_revision?: int|null,
     *     payload?: array<string, mixed>|null,
     *     idempotency_key?: string|null,
     *     expires_at?: Carbon|null,
     * }  $options
     */
    public function queue(
        Installation $installation,
        User $issuedBy,
        DirectiveType $type,
        DirectiveSource $source,
        array $options = [],
    ): Directive {
        $workItem = $options['work_item'] ?? null;
        $feature = $options['feature'] ?? null;

        if (! $installation->remote_directives_enabled) {
            throw ValidationException::withMessages([
                'installation' => 'Remote directives are disabled for this installation.',
            ]);
        }

        if ($installation->disconnected_at !== null || ! $installation->is_enabled) {
            throw ValidationException::withMessages([
                'installation' => 'This installation is disabled or disconnected.',
            ]);
        }

        $this->assertTargets($type, $installation, $workItem, $feature);
        $this->assertNotStale($options, $workItem, $feature);

        $targetStatus = $options['target_status'] ?? null;

        if ($type->requiresTargetStatus()) {
            if (blank($targetStatus) || FeatureStatus::tryFrom((string) $targetStatus) === null) {
                throw ValidationException::withMessages([
                    'target_status' => 'A valid target workflow status is required for this directive.',
                ]);
            }
        }

        if ($type->requiresInstructions() && blank($options['instructions'] ?? null)) {
            throw ValidationException::withMessages([
                'instructions' => 'Instructions are required for this directive.',
            ]);
        }

        $idempotencyKey = $options['idempotency_key'] ?? (string) Str::uuid();

        return DB::transaction(function () use ($installation, $issuedBy, $type, $source, $options, $workItem, $feature, $targetStatus, $idempotencyKey): Directive {
            $existing = Directive::query()
                ->where('installation_id', $installation->id)
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existing !== null) {
                return $existing;
            }

            $directive = Directive::create([
                'installation_id' => $installation->id,
                'issued_by_user_id' => $issuedBy->id,
                'work_item_id' => $workItem?->id,
                'feature_id' => $feature?->id,
                'type' => $type,
                'source' => $source,
                'status' => DirectiveStatus::Pending,
                'instructions' => $options['instructions'] ?? null,
                'expected_status' => $options['expected_status'] ?? null,
                'expected_source_revision' => $options['expected_source_revision'] ?? null,
                'target_status' => $targetStatus,
                'payload' => $options['payload'] ?? null,
                'idempotency_key' => $idempotencyKey,
                'available_at' => now(),
                'expires_at' => $options['expires_at']
                    ?? now()->addMinutes((int) config('devcraft.directives.default_ttl_minutes')),
            ]);

            $this->audit->record(
                $source === DirectiveSource::Mcp ? ActorType::Mcp : ActorType::User,
                'directive.queued',
                [
                    'user_id' => $issuedBy->id,
                    'installation_id' => $installation->id,
                    'directive_id' => $directive->id,
                    'entity_type' => $workItem !== null ? 'work_item' : ($feature !== null ? 'feature' : null),
                    'entity_id' => $workItem !== null ? $workItem->id : $feature?->id,
                    'metadata' => ['type' => $type->value, 'source' => $source->value],
                ],
            );

            return $directive;
        });
    }

    /**
     * The directives an installation should process now. Expired directives
     * are transitioned before the pending list is returned.
     *
     * @return Collection<int, Directive>
     */
    public function pendingFor(Installation $installation): Collection
    {
        $this->expireOverdue($installation);

        return Directive::query()
            ->where('installation_id', $installation->id)
            ->whereIn('status', [DirectiveStatus::Pending, DirectiveStatus::Acknowledged])
            ->where('available_at', '<=', now())
            ->orderBy('created_at')
            ->get();
    }

    public function acknowledge(Directive $directive): Directive
    {
        if ($directive->status->isTerminal()) {
            return $directive;
        }

        if ($directive->isExpired()) {
            return $this->transition($directive, DirectiveStatus::Expired, 'Directive expired before acknowledgment.');
        }

        if ($directive->status === DirectiveStatus::Pending) {
            $directive = $this->transition($directive, DirectiveStatus::Acknowledged);
            $directive->forceFill(['acknowledged_at' => now()])->save();
        }

        return $directive;
    }

    /**
     * Record an execution event reported by the DevCraft service. Events are
     * deduplicated by source event id and appended; the directive's status
     * follows the newest event.
     *
     * @param  array{source_event_id?: string|null, new_status: string, message?: string|null, payload?: array<string, mixed>|null, result?: array<string, mixed>|null, occurred_at?: string|null}  $data
     */
    public function recordEvent(Directive $directive, array $data): DirectiveEvent
    {
        $newStatus = DirectiveStatus::from($data['new_status']);
        $sourceEventId = $data['source_event_id'] ?? null;

        return DB::transaction(function () use ($directive, $data, $newStatus, $sourceEventId): DirectiveEvent {
            if ($sourceEventId !== null) {
                $existing = DirectiveEvent::query()
                    ->where('directive_id', $directive->id)
                    ->where('source_event_id', $sourceEventId)
                    ->first();

                if ($existing !== null) {
                    return $existing;
                }
            }

            $event = DirectiveEvent::create([
                'directive_id' => $directive->id,
                'source_event_id' => $sourceEventId,
                'previous_status' => $directive->status,
                'new_status' => $newStatus,
                'message' => $data['message'] ?? null,
                'payload' => $data['payload'] ?? null,
                'occurred_at' => isset($data['occurred_at']) ? now()->parse($data['occurred_at']) : now(),
                'received_at' => now(),
            ]);

            $updates = ['status' => $newStatus];

            if ($newStatus === DirectiveStatus::Acknowledged && $directive->acknowledged_at === null) {
                $updates['acknowledged_at'] = now();
            }

            if ($newStatus === DirectiveStatus::InProgress && $directive->started_at === null) {
                $updates['started_at'] = now();
            }

            if ($newStatus->isTerminal()) {
                $updates['completed_at'] = now();
            }

            if ($newStatus === DirectiveStatus::Failed || $newStatus === DirectiveStatus::Rejected) {
                $updates['last_error'] = $data['message'] ?? null;
            }

            if (isset($data['result'])) {
                $updates['result'] = $data['result'];
            }

            $directive->forceFill($updates)->save();

            return $event;
        });
    }

    public function expireOverdue(Installation $installation): void
    {
        Directive::query()
            ->where('installation_id', $installation->id)
            ->whereIn('status', [DirectiveStatus::Pending, DirectiveStatus::Acknowledged])
            ->whereNotNull('expires_at')
            ->where('expires_at', '<', now())
            ->get()
            ->each(fn (Directive $directive) => $this->transition($directive, DirectiveStatus::Expired, 'Directive expired before execution.'));
    }

    protected function transition(Directive $directive, DirectiveStatus $status, ?string $message = null): Directive
    {
        DirectiveEvent::create([
            'directive_id' => $directive->id,
            'previous_status' => $directive->status,
            'new_status' => $status,
            'message' => $message,
            'occurred_at' => now(),
            'received_at' => now(),
        ]);

        $directive->forceFill([
            'status' => $status,
            'completed_at' => $status->isTerminal() ? now() : $directive->completed_at,
        ])->save();

        return $directive;
    }

    protected function assertTargets(
        DirectiveType $type,
        Installation $installation,
        ?WorkItem $workItem,
        ?Feature $feature,
    ): void {
        if ($type->requiresWorkItem() && $workItem === null) {
            throw ValidationException::withMessages([
                'work_item' => "A Work Item target is required for {$type->value} directives.",
            ]);
        }

        if ($type->requiresFeature() && $feature === null) {
            throw ValidationException::withMessages([
                'feature' => "A Feature target is required for {$type->value} directives.",
            ]);
        }

        if ($type === DirectiveType::ProvideInstructions && $workItem === null && $feature === null) {
            throw ValidationException::withMessages([
                'target' => 'ProvideInstructions requires a Work Item or Feature target.',
            ]);
        }

        if ($workItem !== null && $workItem->installation_id !== $installation->id) {
            throw ValidationException::withMessages([
                'work_item' => 'The Work Item does not belong to this installation.',
            ]);
        }

        if ($feature !== null && $feature->installation_id !== $installation->id) {
            throw ValidationException::withMessages([
                'feature' => 'The Feature does not belong to this installation.',
            ]);
        }
    }

    /**
     * Reject stale directives: when the caller states its expectation of the
     * target's current status or revision and reality has moved on, the
     * directive is refused instead of queued.
     *
     * @param  array<string, mixed>  $options
     */
    protected function assertNotStale(array $options, ?WorkItem $workItem, ?Feature $feature): void
    {
        $expectedStatus = $options['expected_status'] ?? null;
        $expectedRevision = $options['expected_source_revision'] ?? null;
        $target = $feature ?? $workItem;

        if ($target === null) {
            return;
        }

        if ($expectedStatus !== null && $target->status->value !== $expectedStatus) {
            throw ValidationException::withMessages([
                'expected_status' => "Stale directive rejected: the target is now {$target->status->value}, not {$expectedStatus}.",
            ]);
        }

        if ($expectedRevision !== null && (int) $target->source_revision !== (int) $expectedRevision) {
            throw ValidationException::withMessages([
                'expected_source_revision' => 'Stale directive rejected: the target has been synchronized past the expected revision.',
            ]);
        }
    }
}
