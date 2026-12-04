<?php

namespace App\Enums;

enum SyncBatchStatus: string
{
    case Received = 'Received';
    case Processed = 'Processed';
    case Failed = 'Failed';
}
