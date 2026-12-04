<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\DirectiveStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\DirectiveResource;
use App\Models\Directive;
use App\Models\Installation;
use App\Services\Directives\DirectiveService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class DirectiveController extends Controller
{
    public function __construct(protected DirectiveService $directives) {}

    public function pending(Request $request): AnonymousResourceCollection
    {
        /** @var Installation $installation */
        $installation = $request->attributes->get('installation');

        return DirectiveResource::collection(
            $this->directives->pendingFor($installation)->loadMissing(['workItem', 'feature'])
        );
    }

    public function acknowledge(Request $request, string $directiveId): DirectiveResource
    {
        $directive = $this->resolveDirective($request, $directiveId);

        return new DirectiveResource(
            $this->directives->acknowledge($directive)->loadMissing(['workItem', 'feature'])
        );
    }

    public function events(Request $request, string $directiveId): JsonResponse
    {
        $validated = $request->validate([
            'source_event_id' => ['nullable', 'uuid'],
            'new_status' => ['required', Rule::enum(DirectiveStatus::class)],
            'message' => ['nullable', 'string'],
            'payload' => ['nullable', 'array'],
            'result' => ['nullable', 'array'],
            'occurred_at' => ['nullable', 'date'],
        ]);

        $directive = $this->resolveDirective($request, $directiveId);
        $event = $this->directives->recordEvent($directive, $validated);

        return response()->json([
            'event_id' => $event->id,
            'directive' => new DirectiveResource($directive->refresh()),
        ], 201);
    }

    protected function resolveDirective(Request $request, string $directiveId): Directive
    {
        /** @var Installation $installation */
        $installation = $request->attributes->get('installation');

        return Directive::query()
            ->where('installation_id', $installation->id)
            ->where('id', $directiveId)
            ->firstOrFail();
    }
}
