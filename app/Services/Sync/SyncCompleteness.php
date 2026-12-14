<?php

namespace App\Services\Sync;

use App\Enums\SyncRejectionReason;
use App\Models\Installation;
use App\Models\Project;
use App\Models\SyncRejection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * Read-only counts that show how much of an installation reached Manager:
 * live and deleted rows per entity type and per project, and open
 * rejections per entity type and reason.
 */
class SyncCompleteness
{
    /**
     * Child entity types counted per project, and how each reaches its project.
     *
     * @var array<string, string>
     */
    protected const array PROJECT_CHILDREN = [
        'repos' => 'project_id',
        'work_item_projects' => 'project_id',
        'features' => 'project_id',
        'feature_docs' => 'features.project_id',
        'feature_logs' => 'features.project_id',
    ];

    /**
     * @return list<array{entity_type: string, live: int, deleted: int}>
     */
    public function countsByType(Installation $installation): array
    {
        $counts = [];

        foreach (SyncService::ENTITY_APPLIERS as $entityType => $applierClass) {
            /** @var class-string<Model> $modelClass */
            $modelClass = app($applierClass)->modelClass();

            $row = $modelClass::query()
                ->withoutGlobalScopes()
                ->where('installation_id', $installation->id)
                ->toBase()
                ->selectRaw('count(*) as total, sum(case when deleted_at is null then 1 else 0 end) as live')
                ->first();

            $total = (int) ($row->total ?? 0);
            $live = (int) ($row->live ?? 0);
            $counts[] = ['entity_type' => $entityType, 'live' => $live, 'deleted' => $total - $live];
        }

        return $counts;
    }

    /**
     * Every project, deleted ones included, with live and deleted counts of
     * its children.
     *
     * @return list<array{id: string, name: string, deleted: bool, local_only: bool, counts: array<string, array{live: int, deleted: int}>}>
     */
    public function countsByProject(Installation $installation): array
    {
        $children = collect(self::PROJECT_CHILDREN)
            ->map(fn (string $projectColumn, string $entityType): Collection => $this->childCounts($installation, $entityType, $projectColumn));

        return array_values(Project::withTrashed()
            ->where('installation_id', $installation->id)
            ->orderBy('name')
            ->get(['id', 'name', 'remote_repo_url', 'deleted_at'])
            ->map(fn (Project $project): array => [
                'id' => $project->id,
                'name' => $project->name,
                'deleted' => $project->trashed(),
                'local_only' => $project->isLocalOnly(),
                'counts' => $children->map(fn (Collection $counts): array => $counts->get($project->id, ['live' => 0, 'deleted' => 0]))->all(),
            ])
            ->all());
    }

    /**
     * @return list<array{entity_type: string, reason: SyncRejectionReason, total: int}>
     */
    public function openRejectionCounts(Installation $installation): array
    {
        return array_values(SyncRejection::query()
            ->where('installation_id', $installation->id)
            ->open()
            ->toBase()
            ->selectRaw('entity_type, reason_code, count(*) as total')
            ->groupBy('entity_type', 'reason_code')
            ->orderBy('entity_type')
            ->orderBy('reason_code')
            ->get()
            ->map(fn (object $row): array => [
                'entity_type' => (string) $row->entity_type,
                'reason' => SyncRejectionReason::from((string) $row->reason_code),
                'total' => (int) $row->total,
            ])
            ->all());
    }

    /**
     * Open rejections, newest first, searchable by source id or message.
     *
     * @return LengthAwarePaginator<int, SyncRejection>
     */
    public function openRejections(Installation $installation, string $search, ?string $entityType, ?string $reason, int $perPage = 25): LengthAwarePaginator
    {
        return SyncRejection::query()
            ->where('installation_id', $installation->id)
            ->open()
            ->when($entityType, fn (Builder $query) => $query->where('entity_type', $entityType))
            ->when($reason, fn (Builder $query) => $query->where('reason_code', $reason))
            ->when(trim($search) !== '', fn (Builder $query) => $query->where(fn (Builder $inner) => $inner
                ->where('source_id', 'like', '%'.trim($search).'%')
                ->orWhere('message', 'like', '%'.trim($search).'%')))
            ->orderByDesc('last_seen_at')
            ->orderBy('id')
            ->paginate($perPage);
    }

    /**
     * @return Collection<string, array{live: int, deleted: int}>
     */
    protected function childCounts(Installation $installation, string $entityType, string $projectColumn): Collection
    {
        $total = $this->groupedCounts($installation, $entityType, $projectColumn, liveOnly: false);
        $live = $this->groupedCounts($installation, $entityType, $projectColumn, liveOnly: true);

        return $total->map(fn (int $count, string $projectId): array => [
            'live' => $live->get($projectId, 0),
            'deleted' => $count - $live->get($projectId, 0),
        ]);
    }

    /**
     * Row counts of one child type keyed by project id.
     *
     * @return Collection<string, int>
     */
    protected function groupedCounts(Installation $installation, string $entityType, string $projectColumn, bool $liveOnly): Collection
    {
        /** @var class-string<Model> $modelClass */
        $modelClass = app(SyncService::ENTITY_APPLIERS[$entityType])->modelClass();
        $table = (new $modelClass)->getTable();

        return $modelClass::query()
            ->withoutGlobalScopes()
            ->toBase()
            ->when(str_starts_with($projectColumn, 'features.'), fn ($query) => $query->join('features', 'features.id', '=', "{$table}.feature_id"))
            ->where("{$table}.installation_id", $installation->id)
            ->when($liveOnly, fn ($query) => $query->whereNull("{$table}.deleted_at"))
            ->select("{$projectColumn} as project_id")
            ->selectRaw('count(*) as total')
            ->groupBy($projectColumn)
            ->get()
            ->mapWithKeys(fn (object $row): array => [(string) $row->project_id => (int) $row->total]);
    }
}
