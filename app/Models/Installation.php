<?php

namespace App\Models;

use App\Enums\InstallationRole;
use App\Enums\InstallationStatus;
use Carbon\CarbonInterface;
use Database\Factories\InstallationFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $owner_user_id
 * @property string $installation_key
 * @property string $name
 * @property string $hostname
 * @property string|null $description
 * @property string|null $operating_system
 * @property string|null $devcraft_version
 * @property string|null $service_version
 * @property int|null $source_schema_version
 * @property string|null $protocol_version
 * @property int $sync_interval_seconds
 * @property int|null $active_work_count
 * @property int|null $active_agent_count
 * @property Carbon $registered_at
 * @property Carbon|null $last_heartbeat_at
 * @property Carbon|null $last_successful_sync_at
 * @property Carbon|null $last_failed_sync_at
 * @property Carbon|null $last_partial_sync_at
 * @property string|null $last_partial_sync_message
 * @property string|null $last_sync_error
 * @property bool $is_enabled
 * @property bool $remote_directives_enabled
 * @property Carbon|null $disconnected_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
class Installation extends Model
{
    /** @use HasFactory<InstallationFactory> */
    use HasFactory, HasUuids, SoftDeletes;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'source_schema_version' => 'integer',
            'sync_interval_seconds' => 'integer',
            'active_work_count' => 'integer',
            'active_agent_count' => 'integer',
            'registered_at' => 'datetime',
            'last_heartbeat_at' => 'datetime',
            'last_successful_sync_at' => 'datetime',
            'last_failed_sync_at' => 'datetime',
            'last_partial_sync_at' => 'datetime',
            'is_enabled' => 'boolean',
            'remote_directives_enabled' => 'boolean',
            'disconnected_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    /**
     * @return HasMany<InstallationUser, $this>
     */
    public function installationUsers(): HasMany
    {
        return $this->hasMany(InstallationUser::class);
    }

    /**
     * @return HasMany<InstallationOauthGrant, $this>
     */
    public function oauthGrants(): HasMany
    {
        return $this->hasMany(InstallationOauthGrant::class);
    }

    /**
     * @return HasMany<Project, $this>
     */
    public function projects(): HasMany
    {
        return $this->hasMany(Project::class);
    }

    /**
     * @return HasMany<RepoGroup, $this>
     */
    public function repoGroups(): HasMany
    {
        return $this->hasMany(RepoGroup::class);
    }

    /**
     * @return HasMany<Repo, $this>
     */
    public function repos(): HasMany
    {
        return $this->hasMany(Repo::class);
    }

    /**
     * @return HasMany<WorkItem, $this>
     */
    public function workItems(): HasMany
    {
        return $this->hasMany(WorkItem::class);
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
     * @return HasMany<SyncSession, $this>
     */
    public function syncSessions(): HasMany
    {
        return $this->hasMany(SyncSession::class);
    }

    /**
     * @return HasMany<SyncCursor, $this>
     */
    public function syncCursors(): HasMany
    {
        return $this->hasMany(SyncCursor::class);
    }

    /**
     * @return HasMany<SyncEpoch, $this>
     */
    public function syncEpochs(): HasMany
    {
        return $this->hasMany(SyncEpoch::class);
    }

    /**
     * @return HasMany<SyncRejection, $this>
     */
    public function syncRejections(): HasMany
    {
        return $this->hasMany(SyncRejection::class);
    }

    /**
     * Compute connectivity from heartbeat and synchronization timestamps.
     */
    public function status(?Carbon $now = null): InstallationStatus
    {
        $now ??= now();

        if ($this->disconnected_at !== null) {
            return InstallationStatus::Disconnected;
        }

        if (! $this->is_enabled) {
            return InstallationStatus::Disabled;
        }

        $lastSeen = collect([$this->last_heartbeat_at, $this->last_successful_sync_at, $this->last_partial_sync_at])
            ->filter()
            ->max();

        if ($lastSeen === null) {
            return InstallationStatus::Offline;
        }

        $interval = max(1, $this->sync_interval_seconds);

        if ($lastSeen->gte($now->copy()->subSeconds($interval * 3))) {
            return InstallationStatus::Online;
        }

        if ($lastSeen->gte($now->copy()->subSeconds(max($interval * 15, 900)))) {
            return InstallationStatus::Stale;
        }

        return InstallationStatus::Offline;
    }

    /**
     * The latest synchronization that reached Manager, successful or partial.
     */
    public function lastSyncAt(): ?CarbonInterface
    {
        return collect([$this->last_successful_sync_at, $this->last_partial_sync_at])->filter()->max();
    }

    /**
     * Whether the latest synchronization left records behind.
     */
    public function lastSyncWasPartial(): bool
    {
        return $this->last_partial_sync_at !== null
            && ($this->last_successful_sync_at === null || $this->last_partial_sync_at->gt($this->last_successful_sync_at));
    }

    /**
     * Rejected records still waiting for a fix. Uses a preloaded
     * open_rejections_count when the query provided one.
     */
    public function openRejectionCount(): int
    {
        return (int) ($this->getAttribute('open_rejections_count') ?? $this->syncRejections()->open()->count());
    }

    public function isOnline(): bool
    {
        return $this->status() === InstallationStatus::Online;
    }

    /**
     * The role the given user holds on this installation, or null when none.
     */
    public function roleFor(User $user): ?InstallationRole
    {
        if ($this->owner_user_id === $user->id) {
            return InstallationRole::Owner;
        }

        $membership = $this->installationUsers->firstWhere('user_id', $user->id)
            ?? $this->installationUsers()->where('user_id', $user->id)->first();

        return $membership?->role;
    }
}
