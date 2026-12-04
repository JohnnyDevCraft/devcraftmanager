<?php

namespace App\Enums;

enum SyncType: string
{
    case Full = 'Full';
    case Incremental = 'Incremental';
    case Reconciliation = 'Reconciliation';

    public function isAuthoritativeSnapshot(): bool
    {
        return $this === self::Full || $this === self::Reconciliation;
    }
}
