<?php

namespace App\Models;

use App\Enums\ProjectLinkSource;
use App\Models\Concerns\SynchronizedEntity;
use App\Models\Contracts\SynchronizedModel;
use Database\Factories\WorkItemProjectFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $installation_id
 * @property string $source_id
 * @property int $source_revision
 * @property Carbon $synced_at
 * @property string $work_item_id
 * @property string $project_id
 * @property bool $writes
 * @property ProjectLinkSource $added_by
 * @property bool $changed_by_agent
 */
class WorkItemProject extends Model implements SynchronizedModel
{
    /** @use HasFactory<WorkItemProjectFactory> */
    use HasFactory, SynchronizedEntity;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'synced_at' => 'datetime',
            'writes' => 'boolean',
            'added_by' => ProjectLinkSource::class,
            'changed_by_agent' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<WorkItem, $this>
     */
    public function workItem(): BelongsTo
    {
        return $this->belongsTo(WorkItem::class);
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
