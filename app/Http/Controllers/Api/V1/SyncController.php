<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\SyncType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\CompleteSyncSessionRequest;
use App\Http\Requests\Api\V1\SyncInventoryRequest;
use App\Http\Resources\SyncCursorResource;
use App\Http\Resources\SyncInventoryRecordResource;
use App\Http\Resources\SyncSessionResource;
use App\Models\Installation;
use App\Models\SyncSession;
use App\Services\Sync\SyncInventory;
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

    /**
     * Every source id Manager holds for one entity type, with its revision,
     * epoch and state, so a client can find records that never arrived.
     */
    public function inventory(SyncInventoryRequest $request, SyncInventory $inventory): AnonymousResourceCollection
    {
        /** @var Installation $installation */
        $installation = $request->attributes->get('installation');

        $page = $inventory->page($installation, $request->validated('entity_type'), $request->validated('cursor'), $request->perPage());

        return SyncInventoryRecordResource::collection($page['records'])
            ->additional(['meta' => ['next_cursor' => $page['next_cursor']]]);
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

    public function completeSession(CompleteSyncSessionRequest $request, string $sessionId): SyncSessionResource
    {
        $session = $this->resolveSession($request, $sessionId);
        $errorMessage = $request->validated('error_message');

        if ($errorMessage !== null) {
            $session->forceFill(['error_message' => $errorMessage])->save();
        }

        $session = $this->sync->completeSession(
            $session,
            $request->reportedStatus(),
            $request->declaresCoverageComplete(),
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
