<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\SyncSessionStatus;
use App\Enums\SyncType;
use App\Http\Controllers\Controller;
use App\Http\Resources\SyncCursorResource;
use App\Http\Resources\SyncSessionResource;
use App\Models\Installation;
use App\Models\SyncSession;
use App\Services\Sync\SyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class SyncController extends Controller
{
    public function __construct(protected SyncService $sync) {}

    public function cursors(Request $request): AnonymousResourceCollection
    {
        /** @var Installation $installation */
        $installation = $request->attributes->get('installation');

        return SyncCursorResource::collection(
            $installation->syncCursors()->orderBy('entity_type')->get()
        );
    }

    public function startSession(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'client_request_id' => ['required', 'uuid'],
            'sync_type' => ['required', Rule::enum(SyncType::class)],
            'source_epoch' => ['required', 'uuid'],
        ]);

        /** @var Installation $installation */
        $installation = $request->attributes->get('installation');

        $session = $this->sync->startSession(
            $installation,
            $validated['client_request_id'],
            SyncType::from($validated['sync_type']),
            $validated['source_epoch'],
        );

        return (new SyncSessionResource($session))
            ->response()
            ->setStatusCode($session->wasRecentlyCreated ? 201 : 200);
    }

    public function applyBatch(Request $request, string $sessionId, int $batchNumber): JsonResponse
    {
        $validated = $request->validate([
            'entity_type' => ['required', 'string', 'max:100'],
            'payload_hash' => ['required', 'string', 'size:64'],
            'records' => ['present', 'array'],
        ]);

        $session = $this->resolveSession($request, $sessionId);

        $batch = $this->sync->applyBatch(
            $session,
            $batchNumber,
            $validated['entity_type'],
            strtolower($validated['payload_hash']),
            $validated['records'],
        );

        return response()->json([
            'batch_number' => $batch->batch_number,
            'entity_type' => $batch->entity_type,
            'status' => $batch->status->value,
            'record_count' => $batch->record_count,
            'session' => new SyncSessionResource($session->refresh()),
        ]);
    }

    public function completeSession(Request $request, string $sessionId): SyncSessionResource
    {
        $validated = $request->validate([
            'status' => ['nullable', Rule::enum(SyncSessionStatus::class)],
            'error_message' => ['nullable', 'string'],
        ]);

        $session = $this->resolveSession($request, $sessionId);

        if (isset($validated['error_message'])) {
            $session->forceFill(['error_message' => $validated['error_message']])->save();
        }

        $session = $this->sync->completeSession(
            $session,
            isset($validated['status']) ? SyncSessionStatus::from($validated['status']) : null,
        );

        return new SyncSessionResource($session);
    }

    protected function resolveSession(Request $request, string $sessionId): SyncSession
    {
        /** @var Installation $installation */
        $installation = $request->attributes->get('installation');

        return SyncSession::query()
            ->where('installation_id', $installation->id)
            ->where('id', $sessionId)
            ->firstOrFail();
    }
}
