<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Sync\SyncCapabilities;
use Illuminate\Http\JsonResponse;
use Laravel\Passport\Client;
use Laravel\Passport\Passport;

class DesktopClientController extends Controller
{
    /**
     * Publish the public OAuth client DevCraft desktop installations use,
     * so an installation can learn it from the server it connects to.
     */
    public function show(SyncCapabilities $capabilities): JsonResponse
    {
        /** @var array{client_id: string|null, redirect_uri: string, scopes: list<string>, protocol_version: string, capabilities: list<string>} $settings */
        $settings = config('devcraft.desktop_client');

        $client = $this->findPublishableClient($settings['client_id'], $settings['redirect_uri']);

        if ($client === null) {
            return response()->json(['message' => 'Desktop client is not configured.'], 404);
        }

        $origin = rtrim((string) config('app.url'), '/');

        return response()->json([
            'client_id' => (string) $client->getKey(),
            'authorize_url' => $origin.'/oauth/authorize',
            'token_url' => $origin.'/oauth/token',
            'redirect_uri' => $settings['redirect_uri'],
            'scopes' => array_values($settings['scopes']),
            'pkce' => 'S256',
            'protocol_version' => $settings['protocol_version'],
            'capabilities' => $capabilities->advertised(),
        ]);
    }

    /**
     * Find the configured client only when it is safe to publish: it exists,
     * is not revoked, has no secret and registers exactly the desktop redirect.
     */
    protected function findPublishableClient(?string $clientId, string $redirectUri): ?Client
    {
        if ($clientId === null || $clientId === '') {
            return null;
        }

        $client = Passport::client()->newQuery()->whereKey($clientId)->first();

        if ($client === null || $client->revoked || $client->confidential()) {
            return null;
        }

        return $client->getAttribute('redirect_uris') === [$redirectUri] ? $client : null;
    }
}
