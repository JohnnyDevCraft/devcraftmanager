<?php

namespace App\Mcp\Tools;

use App\Models\Installation;
use App\Models\User;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;

class ListSystemsTool extends BaseTool
{
    protected string $name = 'list_systems';

    protected string $description = 'List every connected DevCraft SDLC installation (system) you may view, with its connectivity status and last synchronization time.';

    protected function execute(Request $request, User $user): Response|ResponseFactory
    {
        $systems = Installation::query()
            ->whereIn('id', $this->visibleInstallationIds($user))
            ->orderBy('name')
            ->get()
            ->map(fn (Installation $installation): array => $this->installationSummary($installation));

        return Response::structured(['systems' => $systems->all()]);
    }
}
