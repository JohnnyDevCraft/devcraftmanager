<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ActorType;
use App\Enums\InstallationRole;
use App\Http\Controllers\Controller;
use App\Http\Resources\InstallationResource;
use App\Models\Installation;
use App\Models\InstallationOauthGrant;
use App\Models\InstallationUser;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Passport\AccessToken;

class InstallationController extends Controller
{
    public function __construct(protected AuditLogger $audit) {}

    /**
     * Register a DevCraft installation (or re-register an existing one) and
     * bind it to the authenticated user's OAuth client.
     */
    public function register(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'installation_key' => ['required', 'uuid'],
            'name' => ['required', 'string', 'max:255'],
            'hostname' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'operating_system' => ['nullable', 'string', 'max:100'],
            'devcraft_version' => ['nullable', 'string', 'max:50'],
            'service_version' => ['nullable', 'string', 'max:50'],
            'source_schema_version' => ['nullable', 'integer', 'min:0'],
            'protocol_version' => ['nullable', 'string', 'max:32'],
            'sync_interval_seconds' => ['nullable', 'integer', 'min:15', 'max:86400'],
        ]);

        $user = $request->user('api');
        $token = $user->token();

        if (! $token instanceof AccessToken) {
            return response()->json(['message' => 'An OAuth access token is required.'], 401);
        }

        $clientId = $token->oauth_client_id;

        $existing = Installation::withTrashed()
            ->where('installation_key', $validated['installation_key'])
            ->first();

        if ($existing !== null && $existing->owner_user_id !== $user->id) {
            return response()->json(['message' => 'This installation key is registered to another account.'], 403);
        }

        $installation = DB::transaction(function () use ($existing, $validated, $user, $token, $clientId): Installation {
            $attributes = [
                ...Arr::except($validated, 'installation_key'),
                'sync_interval_seconds' => $validated['sync_interval_seconds'] ?? 60,
            ];

            if ($existing !== null) {
                if ($existing->trashed()) {
                    $existing->restore();
                }

                $existing->forceFill([...$attributes, 'disconnected_at' => null])->save();
                $installation = $existing;
            } else {
                $installation = Installation::create([
                    ...$attributes,
                    'installation_key' => $validated['installation_key'],
                    'owner_user_id' => $user->id,
                    'registered_at' => now(),
                ]);

                InstallationUser::create([
                    'installation_id' => $installation->id,
                    'user_id' => $user->id,
                    'role' => InstallationRole::Owner,
                ]);
            }

            InstallationOauthGrant::query()->firstOrCreate(
                [
                    'installation_id' => $installation->id,
                    'user_id' => $user->id,
                    'oauth_client_id' => $clientId,
                ],
                [
                    'grant_reference' => (string) Str::uuid(),
                    'scopes' => $token->oauth_scopes ?? ['sync'],
                    'authorized_at' => now(),
                ],
            )->forceFill(['revoked_at' => null])->save();

            return $installation;
        });

        $this->audit->record(ActorType::Installation, 'installation.registered', [
            'user_id' => $user->id,
            'installation_id' => $installation->id,
        ]);

        return (new InstallationResource($installation))
            ->response()
            ->setStatusCode($existing === null ? 201 : 200);
    }

    public function current(Request $request): InstallationResource
    {
        return new InstallationResource($request->attributes->get('installation'));
    }

    public function heartbeat(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'active_work_count' => ['nullable', 'integer', 'min:0'],
            'active_agent_count' => ['nullable', 'integer', 'min:0'],
            'devcraft_version' => ['nullable', 'string', 'max:50'],
            'service_version' => ['nullable', 'string', 'max:50'],
            'source_schema_version' => ['nullable', 'integer', 'min:0'],
            'protocol_version' => ['nullable', 'string', 'max:32'],
            'sync_interval_seconds' => ['nullable', 'integer', 'min:15', 'max:86400'],
        ]);

        /** @var Installation $installation */
        $installation = $request->attributes->get('installation');

        $installation->forceFill([
            ...array_filter($validated, fn ($value) => $value !== null),
            'last_heartbeat_at' => now(),
        ])->save();

        return response()->json([
            'status' => $installation->status()->value,
            'pending_directives' => $installation->directives()
                ->whereIn('status', ['Pending', 'Acknowledged'])
                ->count(),
            'server_time' => now()->toIso8601String(),
        ]);
    }

    public function disconnect(Request $request): JsonResponse
    {
        /** @var Installation $installation */
        $installation = $request->attributes->get('installation');
        $user = $request->user('api');

        DB::transaction(function () use ($installation): void {
            $installation->forceFill(['disconnected_at' => now()])->save();

            $installation->oauthGrants()
                ->whereNull('revoked_at')
                ->update(['revoked_at' => now()]);
        });

        $this->audit->record(ActorType::Installation, 'installation.disconnected', [
            'user_id' => $user->id,
            'installation_id' => $installation->id,
        ]);

        return response()->json(['message' => 'Installation disconnected.']);
    }
}
