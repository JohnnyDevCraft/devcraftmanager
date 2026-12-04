<?php

namespace App\Models;

use App\Models\Concerns\SynchronizedEntity;
use App\Models\Contracts\SynchronizedModel;
use Database\Factories\RepoGroupFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $installation_id
 * @property string $source_id
 * @property int $source_revision
 * @property Carbon $synced_at
 * @property string $name
 * @property string|null $path
 * @property bool $for_prs
 * @property int $sort_order
 */
class RepoGroup extends Model implements SynchronizedModel
{
    /** @use HasFactory<RepoGroupFactory> */
    use HasFactory, SynchronizedEntity;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'synced_at' => 'datetime',
            'for_prs' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /**
     * @return HasMany<Repo, $this>
     */
    public function repos(): HasMany
    {
        return $this->hasMany(Repo::class);
    }
}
