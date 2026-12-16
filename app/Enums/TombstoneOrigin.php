<?php

namespace App\Enums;

/**
 * Who decided a synchronized record was deleted: the source installation, or
 * a Manager reconciliation that did not receive it. Inferred tombstones yield
 * to a live record at the same or a higher revision.
 */
enum TombstoneOrigin: string
{
    case Source = 'source';
    case Inferred = 'inferred';
}
