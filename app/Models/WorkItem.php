<?php

namespace App\Models;

use App\Enums\AutomationLevel;
use App\Enums\WorkItemStatus;
use App\Enums\WorkItemSystem;
use App\Models\Concerns\SynchronizedEntity;
use App\Models\Contracts\SynchronizedModel;
use Database\Factories\WorkItemFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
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
 * @property int $number
 * @property string $name
 * @property string|null $description
 * @property string|null $repo_steps
 * @property string|null $acceptance_criteria
 * @property WorkItemSystem $system
 * @property string|null $external_id
 * @property string|null $external_url
 * @property Carbon $date_created
 * @property WorkItemStatus $status
 * @property Carbon|null $date_completed
 * @property AutomationLevel $automation_level
 * @property string|null $last_error
 * @property Carbon|null $last_error_at
 * @property Carbon|null $last_error_dismissed_at
 * @property-read string $display_number
 * @property-read string $title_id
 * @property-read bool $error_dismissed
 */
class WorkItem extends Model implements SynchronizedModel
{
    /** @use HasFactory<WorkItemFactory> */
    use HasFactory, SynchronizedEntity;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'synced_at' => 'datetime',
            'number' => 'integer',
            'system' => WorkItemSystem::class,
            'date_created' => 'datetime',
            'status' => WorkItemStatus::class,
            'date_completed' => 'datetime',
            'automation_level' => AutomationLevel::class,
            'last_error_at' => 'datetime',
            'last_error_dismissed_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<WorkItemProject, $this>
     */
    public function workItemProjects(): HasMany
    {
        return $this->hasMany(WorkItemProject::class);
    }

    /**
     * @return HasMany<Feature, $this>
     */
    public function features(): HasMany
    {
        return $this->hasMany(Feature::class);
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
     * The DevCraft display number, shown as WI-{number}.
     *
     * @return Attribute<non-falsy-string&uppercase-string, never>
     */
    protected function displayNumber(): Attribute
    {
        return Attribute::get(fn (): string => 'WI-'.$this->number);
    }

    /**
     * The identifier used in titles: the external tracker's id, or the display number.
     *
     * @return Attribute<string, never>
     */
    protected function titleId(): Attribute
    {
        return Attribute::get(fn (): string => filled($this->external_id) ? $this->external_id : $this->display_number);
    }

    /**
     * True when the operator dismissed the current error: a dismissal exists and
     * is not older than the error itself.
     *
     * @return Attribute<bool, never>
     */
    protected function errorDismissed(): Attribute
    {
        return Attribute::get(function (): bool {
            if ($this->last_error_dismissed_at === null) {
                return false;
            }

            return $this->last_error_at === null
                || $this->last_error_dismissed_at->gte($this->last_error_at);
        });
    }

    public function hasActiveError(): bool
    {
        return filled($this->last_error) && ! $this->error_dismissed;
    }

    public function isBlocked(): bool
    {
        return $this->status === WorkItemStatus::Blocked;
    }
}
