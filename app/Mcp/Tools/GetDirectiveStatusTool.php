<?php

namespace App\Mcp\Tools;

use App\Models\Directive;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;

class GetDirectiveStatusTool extends BaseTool
{
    protected string $name = 'get_directive_status';

    protected string $description = 'Get one directive\'s current status, event timeline and result. Use this to poll for the outcome of a queued directive.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'directive_id' => $schema->string()->description('The directive id returned by a write tool.')->required(),
        ];
    }

    protected function execute(Request $request, User $user): Response|ResponseFactory
    {
        $validated = $request->validate(['directive_id' => ['required', 'uuid']]);

        $directive = $this->findAccessible(Directive::class, $user, $validated['directive_id']);

        return Response::structured([
            ...$this->directiveSummary($directive),
            'instructions' => $directive->instructions,
            'target_status' => $directive->target_status,
            'acknowledged_at' => $directive->acknowledged_at?->toIso8601String(),
            'started_at' => $directive->started_at?->toIso8601String(),
            'expires_at' => $directive->expires_at?->toIso8601String(),
            'events' => $directive->events()
                ->orderBy('received_at')
                ->get()
                ->map(fn ($event): array => [
                    'previous_status' => $event->previous_status?->value,
                    'new_status' => $event->new_status->value,
                    'message' => $event->message,
                    'occurred_at' => $event->occurred_at?->toIso8601String(),
                ])->all(),
        ]);
    }
}
