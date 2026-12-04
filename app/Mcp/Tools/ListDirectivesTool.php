<?php

namespace App\Mcp\Tools;

use App\Enums\DirectiveStatus;
use App\Models\Directive;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;

class ListDirectivesTool extends BaseTool
{
    protected string $name = 'list_directives';

    protected string $description = 'List the directives queued for one DevCraft installation, newest first, optionally filtered by status.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'system_id' => $schema->string()->description('The installation id from list_systems.')->required(),
            'status' => $schema->string()->enum(array_column(DirectiveStatus::cases(), 'value'))->description('Optional status filter.'),
            'limit' => $schema->integer()->description('Maximum directives to return (default 50, max 200).'),
        ];
    }

    protected function execute(Request $request, User $user): Response|ResponseFactory
    {
        $validated = $request->validate([
            'system_id' => ['required', 'uuid'],
            'status' => ['nullable', Rule::enum(DirectiveStatus::class)],
            'limit' => ['nullable', 'integer', 'min:1', 'max:200'],
        ]);

        $installation = $this->installationFor($user, $validated['system_id']);

        return Response::structured([
            'directives' => $installation->directives()
                ->when(isset($validated['status']), fn ($query) => $query->where('status', $validated['status']))
                ->latest('created_at')
                ->limit($validated['limit'] ?? 50)
                ->get()
                ->map(fn (Directive $directive): array => $this->directiveSummary($directive))
                ->all(),
        ]);
    }
}
