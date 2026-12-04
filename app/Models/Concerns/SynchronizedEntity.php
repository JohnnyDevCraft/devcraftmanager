<?php

namespace App\Models\Concerns;

use App\Models\Installation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Shared behaviour for every entity synchronized from a DevCraft installation.
 */
trait SynchronizedEntity
{
    use HasUuids;
    use SoftDeletes;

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
    public function scopeForInstallation(Builder $query, Installation|string $installation): Builder
    {
        return $query->where(
            $this->qualifyColumn('installation_id'),
            $installation instanceof Installation ? $installation->id : $installation
        );
    }
}
