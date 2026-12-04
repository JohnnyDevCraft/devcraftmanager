<?php

namespace App\Models;

use App\Enums\FeatureStatus;
use App\Models\Concerns\SynchronizedEntity;
use App\Models\Contracts\SynchronizedModel;
use Carbon\CarbonInterface;
use Database\Factories\FeatureFactory;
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
 * @property string $name
 * @property string $description
 * @property Carbon $start_date
 * @property Carbon|null $complete_date
 * @property FeatureStatus $status
 * @property string|null $branch
 * @property string|null $repo_id
 * @property string $project_id
 * @property string $work_item_id
 * @property bool $is_active
 * @property bool $run_requested
 * @property string|null $pull_request_url
 * @property Carbon $status_changed_at
 */
class Feature extends Model implements SynchronizedModel
{
    /** @use HasFactory<FeatureFactory> */
    use HasFactory, SynchronizedEntity;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'synced_at' => 'datetime',
            'start_date' => 'datetime',
            'complete_date' => 'datetime',
            'status' => FeatureStatus::class,
            'is_active' => 'boolean',
            'run_requested' => 'boolean',
            'status_changed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Repo, $this>
     */
    public function repo(): BelongsTo
    {
        return $this->belongsTo(Repo::class);
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * @return BelongsTo<WorkItem, $this>
     */
    public function workItem(): BelongsTo
    {
        return $this->belongsTo(WorkItem::class);
    }

    /**
     * @return HasMany<FeatureDoc, $this>
     */
    public function docs(): HasMany
    {
        return $this->hasMany(FeatureDoc::class);
    }

    /**
     * @return HasMany<FeatureLog, $this>
     */
    public function logs(): HasMany
    {
        return $this->hasMany(FeatureLog::class);
    }

    /**
     * @return HasMany<Directive, $this>
     */
    public function directives(): HasMany
    {
        return $this->hasMany(Directive::class);
    }

    /**
     * @return HasMany<WorkflowHistory, $this>
     */
    public function workflowHistory(): HasMany
    {
        return $this->hasMany(WorkflowHistory::class);
    }

    /**
     * The Feature's Repository Group, determined through its assigned Repo.
     */
    public function repoGroup(): ?RepoGroup
    {
        return $this->repo?->repoGroup;
    }

    public function isBlocked(): bool
    {
        return $this->status === FeatureStatus::Blocked;
    }

    public function timeInCurrentStage(): string
    {
        return $this->status_changed_at->diffForHumans(
            short: true,
            syntax: CarbonInterface::DIFF_ABSOLUTE,
        );
    }
}
