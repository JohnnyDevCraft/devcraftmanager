<?php

namespace App\Models;

use App\Enums\SyncSessionStatus;
use App\Enums\SyncType;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $installation_id
 * @property string $client_request_id
 * @property SyncType $sync_type
 * @property SyncSessionStatus $status
 * @property string $source_epoch
 * @property bool $coverage_complete
 * @property int $records_received
 * @property int $records_created
 * @property int $records_updated
 * @property int $records_deleted
 * @property Carbon $started_at
 * @property Carbon|null $completed_at
 * @property string|null $error_message
 */
class SyncSession extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'sync_type' => SyncType::class,
            'status' => SyncSessionStatus::class,
            'coverage_complete' => 'boolean',
            'records_received' => 'integer',
            'records_created' => 'integer',
            'records_updated' => 'integer',
            'records_deleted' => 'integer',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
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
     * @return HasMany<SyncBatch, $this>
     */
    public function batches(): HasMany
    {
        return $this->hasMany(SyncBatch::class);
    }

    /**
     * @return HasMany<SyncSessionRecord, $this>
     */
    public function records(): HasMany
    {
        return $this->hasMany(SyncSessionRecord::class);
    }

    public function isFinished(): bool
    {
        return in_array($this->status, [
            SyncSessionStatus::Completed,
            SyncSessionStatus::Partial,
            SyncSessionStatus::Failed,
        ], true);
    }
}
