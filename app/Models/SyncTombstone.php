<?php

namespace App\Models;

use App\Enums\TombstoneOrigin;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $installation_id
 * @property string $entity_type
 * @property string $source_id
 * @property string $source_epoch
 * @property int $source_revision
 * @property TombstoneOrigin $origin
 * @property Carbon|null $source_deleted_at
 * @property Carbon $received_at
 */
class SyncTombstone extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'source_revision' => 'integer',
            'origin' => TombstoneOrigin::class,
            'source_deleted_at' => 'datetime',
            'received_at' => 'datetime',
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
