<?php

namespace App\Services\Sync;

use App\Enums\TombstoneOrigin;
use App\Models\Installation;
use App\Models\SyncTombstone;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * What Manager holds for one entity type of an installation: every source id
 * that has a row (trashed rows included), without content. Pages are keyed
 * on source id, the existing (installation_id, source_id) unique index.
 */
class SyncInventory
{
    public const int MAX_PER_PAGE = 500;

    public const string STATE_LIVE = 'live';

    public const string STATE_SOURCE_DELETED = 'source-deleted';

    public const string STATE_INFERRED_DELETED = 'inferred-deleted';

    /**
     * @return array{records: Collection<int, array{source_id: string, source_revision: int, source_epoch: string|null, state: string}>, next_cursor: string|null}
     */
    public function page(Installation $installation, string $entityType, ?string $afterSourceId, int $perPage): array
    {
        /** @var class-string<Model> $modelClass */
        $modelClass = app(SyncService::ENTITY_APPLIERS[$entityType])->modelClass();

        $rows = $modelClass::query()
            ->withoutGlobalScopes()
            ->where('installation_id', $installation->id)
            ->when($afterSourceId !== null, fn ($query) => $query->where('source_id', '>', $afterSourceId))
            ->orderBy('source_id')
            ->limit($perPage + 1)
            ->get(['source_id', 'source_revision', 'source_epoch', 'deleted_at']);

        $hasMore = $rows->count() > $perPage;
        $rows = $rows->take($perPage);
        $tombstones = $this->tombstonesFor($installation, $entityType, $rows);

        return [
            'records' => $rows->map(fn (Model $row): array => [
                'source_id' => (string) $row->getAttribute('source_id'),
                'source_revision' => (int) $row->getAttribute('source_revision'),
                'source_epoch' => $this->epochOf($row),
                'state' => $this->stateOf($row, $tombstones),
            ])->values(),
            'next_cursor' => $hasMore && $rows->isNotEmpty() ? (string) $rows->last()->getAttribute('source_id') : null,
        ];
    }

    protected function epochOf(Model $row): ?string
    {
        $epoch = $row->getAttribute('source_epoch');

        return is_string($epoch) ? $epoch : null;
    }

    /**
     * Tombstones of the page's trashed rows, keyed by source id and epoch.
     *
     * @param  Collection<int, Model>  $rows
     * @return Collection<string, SyncTombstone>
     */
    protected function tombstonesFor(Installation $installation, string $entityType, Collection $rows): Collection
    {
        $trashedIds = $rows->filter(fn (Model $row): bool => $row->getAttribute('deleted_at') !== null)->pluck('source_id');

        if ($trashedIds->isEmpty()) {
            return collect();
        }

        return SyncTombstone::query()
            ->where('installation_id', $installation->id)
            ->where('entity_type', $entityType)
            ->whereIn('source_id', $trashedIds)
            ->get()
            ->keyBy(fn (SyncTombstone $tombstone): string => "{$tombstone->source_id}|{$tombstone->source_epoch}");
    }

    /**
     * A trashed row with no tombstone in its own epoch counts as inferred:
     * a resend restores it.
     *
     * @param  Collection<string, SyncTombstone>  $tombstones
     */
    protected function stateOf(Model $row, Collection $tombstones): string
    {
        if ($row->getAttribute('deleted_at') === null) {
            return self::STATE_LIVE;
        }

        $tombstone = $tombstones->get($row->getAttribute('source_id').'|'.$this->epochOf($row));

        return $tombstone?->origin === TombstoneOrigin::Source
            ? self::STATE_SOURCE_DELETED
            : self::STATE_INFERRED_DELETED;
    }
}
