<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One live record a synchronization session received.
 *
 * @property int $id
 * @property string $sync_session_id
 * @property string $entity_type
 * @property string $source_id
 */
class SyncSessionRecord extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    /**
     * @return BelongsTo<SyncSession, $this>
     */
    public function session(): BelongsTo
    {
        return $this->belongsTo(SyncSession::class, 'sync_session_id');
    }
}
