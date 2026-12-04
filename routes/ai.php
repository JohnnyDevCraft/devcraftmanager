<?php

use App\Mcp\Servers\DevCraftManagerServer;
use Laravel\Mcp\Facades\Mcp;

// OAuth 2.1 discovery and dynamic client registration for MCP clients,
// backed by Laravel Passport.
Mcp::oauthRoutes();

Mcp::web('/mcp', DevCraftManagerServer::class)
    ->middleware(['auth:api'])
    ->name('mcp.manager');
