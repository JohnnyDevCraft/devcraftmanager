<?php

namespace App\Services;

use App\Enums\FeatureStatus;
use App\Enums\RepoCleanupStatus;
use App\Enums\WorkItemStatus;
use App\Models\Feature;
use App\Models\Installation;
use App\Models\Repo;
use App\Models\User;
use App\Models\WorkItem;
use Illuminate\Support\Collection;

/**
 * Derives the consolidated blocked-work view. Blockers are always derived
 * from synchronized DevCraft state; Manager never keeps its own competing
 * blocker records.
 */
class BlockerService
{
    /**
     * The ids of installations a user may view.
     *
     * @return Collection<int, string>
     */
    public function visibleInstallationIds(User $user): Collection
    {
        return Installation::query()
            ->where(function ($query) use ($user): void {
                $query->where('owner_user_id', $user->id)
                    ->orWhereHas('installationUsers', fn ($q) => $q->where('user_id', $user->id));
            })
            ->pluck('id');
    }

    /**
     * Blocked Work Items plus Work Items with an undismissed error.
     *
     * @param  Collection<int, string>  $installationIds
     * @return Collection<int, WorkItem>
     */
    public function blockedWorkItems(Collection $installationIds): Collection
    {
        return WorkItem::query()
            ->whereIn('installation_id', $installationIds)
            ->where(function ($query): void {
                $query->where('status', WorkItemStatus::Blocked)
                    ->orWhere(function ($q): void {
                        $q->whereNotNull('last_error')
                            ->where(function ($inner): void {
                                $inner->whereNull('last_error_dismissed_at')
                                    ->orWhereColumn('last_error_dismissed_at', '<', 'last_error_at');
                            });
                    });
            })
            ->with('installation')
            ->orderByDesc('last_error_at')
            ->get()
            ->filter(fn (WorkItem $workItem): bool => $workItem->isBlocked() || $workItem->hasActiveError())
            ->values();
    }

    /**
     * Blocked Features, with their most recent Block log when available.
     *
     * @param  Collection<int, string>  $installationIds
     * @return Collection<int, Feature>
     */
    public function blockedFeatures(Collection $installationIds): Collection
    {
        return Feature::query()
            ->whereIn('installation_id', $installationIds)
            ->where('status', FeatureStatus::Blocked)
            ->with([
                'installation',
                'project',
                'workItem',
                'logs' => fn ($query) => $query->where('type', 'Block')->orderByDesc('log_date')->limit(1),
            ])
            ->orderBy('status_changed_at')
            ->get();
    }

    /**
     * Repository cleanup failures that affect work assigned to the repo.
     *
     * @param  Collection<int, string>  $installationIds
     * @return Collection<int, Repo>
     */
    public function failedRepoCleanups(Collection $installationIds): Collection
    {
        return Repo::query()
            ->whereIn('installation_id', $installationIds)
            ->where('cleanup_status', RepoCleanupStatus::Failed)
            ->with(['installation', 'project', 'repoGroup', 'features' => fn ($q) => $q->whereIn('status', FeatureStatus::activeStatuses())])
            ->get();
    }
}
