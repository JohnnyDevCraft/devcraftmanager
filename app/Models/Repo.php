<?php

namespace App\Models;

use App\Enums\RepoCleanupStatus;
use App\Models\Concerns\SynchronizedEntity;
use App\Models\Contracts\SynchronizedModel;
use Database\Factories\RepoFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $installation_id
 * @property string $source_id
 * @property int $source_revision
 * @property Carbon $synced_at
 * @property string $project_id
 * @property string|null $repo_group_id
 * @property string $folder_name
 * @property bool $missing
 * @property RepoCleanupStatus $cleanup_status
 * @property string|null $cleanup_error
 * @property Carbon|null $cleanup_at
 * @property string|null $cleanup_feature_source_id
 */
class Repo extends Model implements SynchronizedModel
{
    /** @use HasFactory<RepoFactory> */
    use HasFactory, SynchronizedEntity;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'synced_at' => 'datetime',
            'missing' => 'boolean',
            'cleanup_status' => RepoCleanupStatus::class,
            'cleanup_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * @return BelongsTo<RepoGroup, $this>
     */
    public function repoGroup(): BelongsTo
    {
        return $this->belongsTo(RepoGroup::class);
    }

    /**
     * @return HasMany<Feature, $this>
     */
    public function features(): HasMany
    {
        return $this->hasMany(Feature::class);
    }

    public function hasFailedCleanup(): bool
    {
        return $this->cleanup_status === RepoCleanupStatus::Failed;
    }
}
