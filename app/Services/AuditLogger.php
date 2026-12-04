<?php

namespace App\Services;

use App\Enums\ActorType;
use App\Models\AuditLog;

class AuditLogger
{
    /**
     * Append an audit log entry. Audit logs are append-only and must never
     * contain credentials or sensitive authorization material.
     *
     * @param  array{user_id?: string|null, installation_id?: string|null, directive_id?: string|null, entity_type?: string|null, entity_id?: string|null, request_id?: string|null, metadata?: array<string, mixed>|null}  $context
     */
    public function record(ActorType $actorType, string $action, array $context = []): AuditLog
    {
        return AuditLog::create([
            'actor_type' => $actorType,
            'action' => $action,
            'user_id' => $context['user_id'] ?? null,
            'installation_id' => $context['installation_id'] ?? null,
            'directive_id' => $context['directive_id'] ?? null,
            'entity_type' => $context['entity_type'] ?? null,
            'entity_id' => $context['entity_id'] ?? null,
            'request_id' => $context['request_id'] ?? request()?->header('X-Request-Id'),
            'metadata' => $context['metadata'] ?? null,
            'occurred_at' => now(),
        ]);
    }
}
