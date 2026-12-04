<?php

namespace App\Enums;

enum InstallationRole: string
{
    case Owner = 'Owner';
    case Administrator = 'Administrator';
    case Operator = 'Operator';
    case Viewer = 'Viewer';

    public function canManage(): bool
    {
        return $this !== self::Viewer;
    }

    public function canAdminister(): bool
    {
        return $this === self::Owner || $this === self::Administrator;
    }
}
