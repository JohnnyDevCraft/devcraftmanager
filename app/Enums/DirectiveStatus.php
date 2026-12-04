<?php

namespace App\Enums;

enum DirectiveStatus: string
{
    case Pending = 'Pending';
    case Acknowledged = 'Acknowledged';
    case InProgress = 'InProgress';
    case Completed = 'Completed';
    case Failed = 'Failed';
    case Rejected = 'Rejected';
    case Canceled = 'Canceled';
    case Expired = 'Expired';

    public function isTerminal(): bool
    {
        return in_array($this, [
            self::Completed,
            self::Failed,
            self::Rejected,
            self::Canceled,
            self::Expired,
        ], true);
    }

    /**
     * @return array<int, self>
     */
    public static function openStatuses(): array
    {
        return [self::Pending, self::Acknowledged, self::InProgress];
    }
}
