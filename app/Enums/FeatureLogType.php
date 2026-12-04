<?php

namespace App\Enums;

enum FeatureLogType: string
{
    case Start = 'Start';
    case Block = 'Block';
    case Complete = 'Complete';
    case Comment = 'Comment';
}
