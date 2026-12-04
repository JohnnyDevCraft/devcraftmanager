<?php

namespace App\Models;

use App\Enums\DirectiveSource;
use App\Enums\DirectiveStatus;
use App\Enums\DirectiveType;
use Database\Factories\DirectiveFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $installation_id
 * @property string $issued_by_user_id
 * @property string|null $work_item_id
 * @property string|null $feature_id
 * @property DirectiveType $type
 * @property DirectiveSource $source
 * @property DirectiveStatus $status
 * @property string|null $instructions
 * @property string|null $expected_status
 * @property int|null $expected_source_revision
 * @property string|null $target_status
 * @property array<string, mixed>|null $payload
 * @property string $idempotency_key
 * @property Carbon $available_at
 * @property Carbon|null $expires_at
 * @property Carbon|null $acknowledged_at
 * @property Carbon|null $started_at
 * @property Carbon|null $completed_at
 * @property string|null $last_error
 * @property array<string, mixed>|null $result
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Directive extends Model
{
    /** @use HasFactory<DirectiveFactory> */
    use HasFactory, HasUuids;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'type' => DirectiveType::class,
            'source' => DirectiveSource::class,
            'status' => DirectiveStatus::class,
            'expected_source_revision' => 'integer',
            'payload' => 'array',
            'available_at' => 'datetime',
            'expires_at' => 'datetime',
            'acknowledged_at' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'result' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Installation, $this>
     */
    public function installation(): BelongsTo
    {
        return $this->belongsTo(Installation::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function issuedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by_user_id');
    }

    /**
     * @return BelongsTo<WorkItem, $this>
     */
    public function workItem(): BelongsTo
    {
        return $this->belongsTo(WorkItem::class);
    }

    /**
     * @return BelongsTo<Feature, $this>
     */
    public function feature(): BelongsTo
    {
        return $this->belongsTo(Feature::class);
    }

    /**
     * @return HasMany<DirectiveEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(DirectiveEvent::class);
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function isOpen(): bool
    {
        return in_array($this->status, DirectiveStatus::openStatuses(), true);
    }
}
