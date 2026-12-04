<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $installation_id
 * @property string|null $work_item_id
 * @property string|null $feature_id
 * @property string|null $directive_id
 * @property string|null $source_event_id
 * @property string|null $previous_status
 * @property string $new_status
 * @property string|null $reason
 * @property Carbon|null $occurred_at
 * @property Carbon $observed_at
 */
class WorkflowHistory extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'workflow_history';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'occurred_at' => 'datetime',
            'observed_at' => 'datetime',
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
     * @return BelongsTo<WorkItem, $this>
     */
    public function workItem(): BelongsTo
    {
        return $this->belongsTo(WorkItem::class);
    }

    /**
     * @return BelongsTo<Feature, $this>
     */
    public function feature(): BelongsTo
    {
        return $this->belongsTo(Feature::class);
    }

    /**
     * @return BelongsTo<Directive, $this>
     */
    public function directive(): BelongsTo
    {
        return $this->belongsTo(Directive::class);
    }
}
