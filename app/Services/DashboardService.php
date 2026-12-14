<?php

namespace App\Services;

use App\Enums\DirectiveStatus;
use App\Enums\FeatureStatus;
use App\Enums\WorkItemStatus;
use App\Models\Directive;
use App\Models\Feature;
use App\Models\Installation;
use App\Models\SyncSession;
use App\Models\User;
use App\Models\WorkItem;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class DashboardService
{
    public function __construct(protected BlockerService $blockers) {}

    /**
     * @return EloquentCollection<int, Installation>
     */
    public function installationsFor(User $user): EloquentCollection
    {
        return Installation::query()
            ->whereIn('id', $this->blockers->visibleInstallationIds($user))
            ->withCount(['syncRejections as open_rejections_count' => fn ($query) => $query->open()])
            ->orderBy('name')
            ->get();
    }

    /**
     * Global metrics across every installation the user may view.
     *
     * @return array<string, int>
     */
    public function globalMetrics(User $user): array
    {
        $ids = $this->blockers->visibleInstallationIds($user);

        return [
            'installations' => $ids->count(),
            'online' => Installation::query()->whereIn('id', $ids)->get()
                ->filter(fn (Installation $installation): bool => $installation->isOnline())->count(),
            'active_work_items' => WorkItem::query()->whereIn('installation_id', $ids)
                ->whereIn('status', WorkItemStatus::activeStatuses())->count(),
            'active_features' => Feature::query()->whereIn('installation_id', $ids)
                ->whereIn('status', FeatureStatus::activeStatuses())->count(),
            'blocked_work_items' => $this->blockers->blockedWorkItems($ids)->count(),
            'blocked_features' => $this->blockers->blockedFeatures($ids)->count(),
            'pending_directives' => Directive::query()->whereIn('installation_id', $ids)
                ->whereIn('status', [DirectiveStatus::Pending, DirectiveStatus::Acknowledged, DirectiveStatus::InProgress])->count(),
            'failed_directives' => Directive::query()->whereIn('installation_id', $ids)
                ->where('status', DirectiveStatus::Failed)->count(),
        ];
    }

    /**
     * Recent activity across the user's installations: directives and
     * synchronization sessions, newest first.
     *
     * @return Collection<int, array{type: string, description: string, installation: string, timestamp: Carbon|null}>
     */
    public function recentActivity(User $user, int $limit = 15): Collection
    {
        $ids = $this->blockers->visibleInstallationIds($user);

        $directives = Directive::query()
            ->whereIn('installation_id', $ids)
            ->with(['installation', 'workItem', 'feature'])
            ->latest('updated_at')
            ->limit($limit)
            ->get()
            ->map(fn (Directive $directive): array => [
                'type' => 'directive',
                'description' => "{$directive->type->value} — {$directive->status->value}",
                'installation' => $directive->installation->name,
                'timestamp' => $directive->updated_at,
            ]);

        $sessions = SyncSession::query()
            ->whereIn('installation_id', $ids)
            ->with('installation')
            ->latest('started_at')
            ->limit($limit)
            ->get()
            ->map(fn (SyncSession $session): array => [
                'type' => 'sync',
                'description' => "{$session->sync_type->value} sync — {$session->status->value}",
                'installation' => $session->installation->name,
                'timestamp' => $session->started_at,
            ]);

        return $directives->concat($sessions)
            ->sortByDesc('timestamp')
            ->take($limit)
            ->values();
    }
}
