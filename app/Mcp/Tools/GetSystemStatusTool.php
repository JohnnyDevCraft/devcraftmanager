<?php

namespace App\Mcp\Tools;

use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;

class GetSystemStatusTool extends BaseTool
{
    protected string $name = 'get_system_status';

    protected string $description = 'Get one DevCraft installation: connectivity, versions, sync interval, heartbeat and synchronization timestamps, and the last synchronization error if any.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'system_id' => $schema->string()->description('The installation id from list_systems.')->required(),
        ];
    }

    protected function execute(Request $request, User $user): Response|ResponseFactory
    {
        $validated = $request->validate(['system_id' => ['required', 'uuid']]);

        $installation = $this->installationFor($user, $validated['system_id']);

        return Response::structured([
            ...$this->installationSummary($installation),
            'operating_system' => $installation->operating_system,
            'devcraft_version' => $installation->devcraft_version,
            'service_version' => $installation->service_version,
            'protocol_version' => $installation->protocol_version,
            'sync_interval_seconds' => $installation->sync_interval_seconds,
            'active_agent_count' => $installation->active_agent_count,
            'registered_at' => $installation->registered_at?->toIso8601String(),
            'last_failed_sync_at' => $installation->last_failed_sync_at?->toIso8601String(),
            'last_sync_error' => $installation->last_sync_error,
            'last_partial_sync_message' => $installation->last_partial_sync_message,
            'disconnected_at' => $installation->disconnected_at?->toIso8601String(),
        ]);
    }
}
