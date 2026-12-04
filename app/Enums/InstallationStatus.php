<?php

namespace App\Enums;

enum InstallationStatus: string
{
    case Online = 'Online';
    case Stale = 'Stale';
    case Offline = 'Offline';
    case Disabled = 'Disabled';
    case Disconnected = 'Disconnected';
}
