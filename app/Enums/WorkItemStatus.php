<?php

namespace App\Enums;

enum WorkItemStatus: string
{
    case Unapproved = 'Unapproved';
    case Ready = 'Ready';
    case InProgress = 'InProgress';
    case Blocked = 'Blocked';
    case Complete = 'Complete';
    case Canceled = 'Canceled';

    /**
     * Statuses that count as active work.
     *
     * @return array<int, self>
     */
    public static function activeStatuses(): array
    {
        return [self::Unapproved, self::Ready, self::InProgress, self::Blocked];
    }

    public function isTerminal(): bool
    {
        return $this === self::Complete || $this === self::Canceled;
    }
}
