<?php

namespace App\Exceptions;

use App\Enums\SyncRejectionReason;
use Illuminate\Validation\ValidationException;

/**
 * One synchronized record failed validation. It renders as a 422 that keeps
 * Laravel's message and errors map and adds the record's identity, a reason
 * code and, for a missing parent, the parent's reference.
 */
class SyncRecordRejectedException extends ValidationException
{
    public ?string $entityType = null;

    public ?string $sourceId = null;

    public SyncRejectionReason $reason = SyncRejectionReason::InvalidRecord;

    public ?string $parentEntityType = null;

    public ?string $parentSourceId = null;

    public static function missingParent(string $field, string $parentEntityType, string $parentSourceId): self
    {
        $exception = static::withMessages([
            $field => "Referenced {$parentEntityType} record {$parentSourceId} has not been synchronized.",
        ]);
        $exception->reason = SyncRejectionReason::MissingParent;
        $exception->parentEntityType = $parentEntityType;
        $exception->parentSourceId = $parentSourceId;

        return $exception;
    }

    /**
     * Attach the rejected record's identity, turning a plain validation
     * failure into an invalid_record rejection.
     */
    public static function forRecord(ValidationException $exception, string $entityType, string $sourceId): self
    {
        $rejection = $exception instanceof self
            ? $exception
            : new self($exception->validator, $exception->response, $exception->errorBag);

        $rejection->entityType = $entityType;
        $rejection->sourceId = $sourceId;

        return $rejection;
    }

    /**
     * @return array{message: string, errors: array<string, array<int, string>>, entity_type: string|null, source_id: string|null, reason: string, parent?: array{entity_type: string|null, source_id: string|null}}
     */
    public function toResponseBody(): array
    {
        $body = [
            'message' => $this->getMessage(),
            'errors' => $this->errors(),
            'entity_type' => $this->entityType,
            'source_id' => $this->sourceId,
            'reason' => $this->reason->value,
        ];

        if ($this->reason === SyncRejectionReason::MissingParent) {
            $body['parent'] = ['entity_type' => $this->parentEntityType, 'source_id' => $this->parentSourceId];
        }

        return $body;
    }
}
