<?php

namespace App\Models;

use App\Models\Concerns\SynchronizedEntity;
use App\Models\Contracts\SynchronizedModel;
use Database\Factories\ProjectFactory;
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
 * @property string|null $description
 * @property string|null $remote_repo_url
 * @property string|null $source_epoch
 * @property string $architecture
 * @property string|null $discovery
 * @property string|null $theme
 * @property string|null $design
 * @property string|null $standards
 * @property string|null $model
 * @property string|null $governance
 */
class Project extends Model implements SynchronizedModel
{
    /** @use HasFactory<ProjectFactory> */
    use HasFactory, SynchronizedEntity;

    /**
     * The seven Project documentation fields synchronized from DevCraft.
     *
     * @var array<int, string>
     */
    public const array DOCUMENTATION_FIELDS = [
        'architecture',
        'discovery',
        'theme',
        'design',
        'standards',
        'model',
        'governance',
    ];

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'synced_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<Repo, $this>
     */
    public function repos(): HasMany
    {
        return $this->hasMany(Repo::class);
    }

    /**
     * @return HasMany<Feature, $this>
     */
    public function features(): HasMany
    {
        return $this->hasMany(Feature::class);
    }

    /**
     * @return HasMany<WorkItemProject, $this>
     */
    public function workItemProjects(): HasMany
    {
        return $this->hasMany(WorkItemProject::class);
    }

    /**
     * A local-only project is synchronized without a remote repository URL.
     */
    public function isLocalOnly(): bool
    {
        return $this->remote_repo_url === null || $this->remote_repo_url === '';
    }
}
