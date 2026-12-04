<?php

namespace App\Enums;

enum FeatureStatus: string
{
    case Discovery = 'Discovery';
    case Clarification = 'Clarification';
    case Research = 'Research';
    case Planning = 'Planning';
    case Analysis = 'Analysis';
    case Implementation = 'Implementation';
    case Approval = 'Approval';
    case Complete = 'Complete';
    case Canceled = 'Canceled';
    case Blocked = 'Blocked';

    /**
     * Lifecycle statuses in workflow order, excluding terminal and side statuses.
     *
     * @return array<int, self>
     */
    public static function lifecycleStatuses(): array
    {
        return [
            self::Discovery,
            self::Clarification,
            self::Research,
            self::Planning,
            self::Analysis,
            self::Implementation,
            self::Approval,
        ];
    }

    /**
     * Statuses shown as columns on the Feature Board.
     *
     * @return array<int, self>
     */
    public static function boardStatuses(): array
    {
        return [...self::lifecycleStatuses(), self::Blocked, self::Complete];
    }

    /**
     * @return array<int, self>
     */
    public static function activeStatuses(): array
    {
        return [...self::lifecycleStatuses(), self::Blocked];
    }

    public function isTerminal(): bool
    {
        return $this === self::Complete || $this === self::Canceled;
    }
}
