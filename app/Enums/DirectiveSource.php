<?php

namespace App\Enums;

enum DirectiveSource: string
{
    case Web = 'Web';
    case Mcp = 'MCP';
    case Api = 'API';
}
