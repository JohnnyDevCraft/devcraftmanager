<?php

namespace App\Models;

use App\Enums\SyncRejectionReason;
use Database\Factories\SyncRejectionFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A synchronized record Manager refused. It stays open until the record is
 * accepted or deleted by the source.
 *
 * @property string $id
 * @property string $installation_id
 * @property string $entity_type
 * @property string $source_id
 * @property SyncRejectionReason $reason_code
 * @property string $message
 * @property string|null $parent_entity_type
 * @property string|null $parent_source_id
 * @property Carbon $first_seen_at
 * @property Carbon $last_seen_at
 * @property Carbon|null $resolved_at
 */
class SyncRejection extends Model
{
    /** @use HasFactory<SyncRejectionFactory> */
    use HasFactory, HasUuids;

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'reason_code' => SyncRejectionReason::class,
            'first_seen_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'resolved_at' => 'datetime',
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
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereNull('resolved_at');
    }
}
