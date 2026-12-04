<?php

namespace App\Models;

use App\Enums\SyncBatchStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $sync_session_id
 * @property int $batch_number
 * @property string $entity_type
 * @property string $payload_hash
 * @property int $record_count
 * @property int|null $first_revision
 * @property int|null $last_revision
 * @property SyncBatchStatus $status
 * @property Carbon $received_at
 * @property Carbon|null $processed_at
 * @property string|null $error_message
 */
class SyncBatch extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'batch_number' => 'integer',
            'record_count' => 'integer',
            'first_revision' => 'integer',
            'last_revision' => 'integer',
            'status' => SyncBatchStatus::class,
            'received_at' => 'datetime',
            'processed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<SyncSession, $this>
     */
    public function session(): BelongsTo
    {
        return $this->belongsTo(SyncSession::class, 'sync_session_id');
    }
}
