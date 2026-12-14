<?php

namespace App\Services\Sync;

use App\Models\Installation;
use App\Models\SyncEpoch;

/**
 * Each installation's source epoch history. An installation's first session
 * adopts its epoch; an authoritative session on a new epoch supersedes the
 * previous one, and sessions under a superseded epoch are refused.
 */
class SyncEpochLedger
{
    public function currentEpoch(Installation $installation): ?string
    {
        return SyncEpoch::query()
            ->where('installation_id', $installation->id)
            ->current()
            ->latest('adopted_at')
            ->value('source_epoch');
    }

    public function isSuperseded(Installation $installation, string $sourceEpoch): bool
    {
        return SyncEpoch::query()
            ->where('installation_id', $installation->id)
            ->where('source_epoch', $sourceEpoch)
            ->superseded()
            ->exists();
    }

    /**
     * Adopt the epoch when the installation has none yet.
     */
    public function adoptIfFirst(Installation $installation, string $sourceEpoch): void
    {
        if ($this->currentEpoch($installation) === null) {
            $this->adopt($installation, $sourceEpoch);
        }
    }

    /**
     * Make the epoch current and supersede every other one.
     */
    public function adopt(Installation $installation, string $sourceEpoch): void
    {
        if ($this->currentEpoch($installation) === $sourceEpoch) {
            return;
        }

        SyncEpoch::query()
            ->where('installation_id', $installation->id)
            ->where('source_epoch', '!=', $sourceEpoch)
            ->current()
            ->update(['superseded_at' => now()]);

        SyncEpoch::query()->updateOrCreate(
            ['installation_id' => $installation->id, 'source_epoch' => $sourceEpoch],
            ['adopted_at' => now(), 'superseded_at' => null],
        );
    }
}
