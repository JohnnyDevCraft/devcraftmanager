<?php

namespace App\Enums;

enum ActorType: string
{
    case User = 'User';
    case Installation = 'Installation';
    case Mcp = 'MCP';
    case System = 'System';
}
