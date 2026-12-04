<?php

namespace App\Mcp\Tools;

use App\Enums\DirectiveSource;
use App\Enums\DirectiveType;
use App\Models\Feature;
use App\Models\Installation;
use App\Models\User;
use App\Models\WorkItem;
use App\Services\Directives\DirectiveService;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;

abstract class BaseWriteTool extends BaseTool
{
    protected string $requiredScope = 'mcp:write';

    /**
     * Queue a directive and report its identifier with its actual current
     * status. A queued directive is always reported as Pending; it is never
     * reported as completed until the DevCraft service says so.
     *
     * @param  array<string, mixed>  $options
     */
    protected function queueDirective(
        User $user,
        Installation $installation,
        DirectiveType $type,
        array $options = [],
        ?WorkItem $workItem = null,
        ?Feature $feature = null,
    ): Response|ResponseFactory {
        Gate::forUser($user)->authorize('manage', $installation);

        try {
            $directive = app(DirectiveService::class)->queue($installation, $user, $type, DirectiveSource::Mcp, [
                ...$options,
                'work_item' => $workItem,
                'feature' => $feature,
            ]);
        } catch (ValidationException $exception) {
            return Response::error(collect($exception->errors())->flatten()->implode(' '));
        }

        return Response::structured([
            'directive_id' => $directive->id,
            'status' => $directive->status->value,
            'type' => $directive->type->value,
            'queued' => true,
            'note' => 'The directive is queued; the DevCraft service executes it on its next synchronization cycle. Poll get_directive_status for the outcome.',
        ]);
    }
}
