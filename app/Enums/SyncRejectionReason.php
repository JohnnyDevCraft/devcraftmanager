<?php

namespace App\Enums;

enum SyncRejectionReason: string
{
    case MissingParent = 'missing_parent';
    case InvalidRecord = 'invalid_record';

    public function label(): string
    {
        return match ($this) {
            self::MissingParent => 'Missing parent',
            self::InvalidRecord => 'Invalid record',
        };
    }
}
