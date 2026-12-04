<?php

namespace App\Enums;

enum AutomationLevel: string
{
    case None = 'None';
    case Gated = 'Gated';
    case Full = 'Full';
}
