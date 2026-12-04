<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $installation_id
 * @property string $entity_type
 * @property string $source_epoch
 * @property int $last_applied_revision
 * @property Carbon|null $last_full_sync_at
 * @property Carbon|null $last_incremental_sync_at
 */
class SyncCursor extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'last_applied_revision' => 'integer',
            'last_full_sync_at' => 'datetime',
            'last_incremental_sync_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Installation, $this>
     */
    public function installation(): BelongsTo
    {
        return $this->belongsTo(Installation::class);
    }
}
