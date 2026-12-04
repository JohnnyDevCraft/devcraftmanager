<?php

namespace App\Enums;

enum SyncSessionStatus: string
{
    case Started = 'Started';
    case Processing = 'Processing';
    case Completed = 'Completed';
    case Partial = 'Partial';
    case Failed = 'Failed';
}
