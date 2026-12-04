<?php

namespace App\Enums;

enum RepoCleanupStatus: string
{
    case None = 'None';
    case Pending = 'Pending';
    case Failed = 'Failed';
}
