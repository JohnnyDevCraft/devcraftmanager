<?php

namespace App\Http\Middleware;

use App\Models\Installation;
use App\Models\InstallationOauthGrant;
use Closure;
use Illuminate\Http\Request;
use Laravel\Passport\AccessToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * Binds a synchronization request to one installation.
 *
 * The caller authenticates with a Passport access token and names its
 * installation with the X-Installation-Key header. The request is only
 * allowed when a non-revoked OAuth grant binds that installation to both the
 * authenticated user and the OAuth client the token was issued to. The
 * binding survives token refreshes (the client id is stable) and can never
 * authorize access to a different installation.
 */
class EnsureInstallationBound
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user('api');
        $token = $user?->token();

        if ($user === null || ! $token instanceof AccessToken) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        $installationKey = $request->header('X-Installation-Key');

        if (blank($installationKey)) {
            return response()->json(['message' => 'The X-Installation-Key header is required.'], 400);
        }

        $installation = Installation::query()
            ->where('installation_key', $installationKey)
            ->first();

        if ($installation === null) {
            return response()->json(['message' => 'Unknown installation.'], 404);
        }

        $grant = InstallationOauthGrant::query()
            ->where('installation_id', $installation->id)
            ->where('user_id', $user->id)
            ->where('oauth_client_id', $token->oauth_client_id)
            ->whereNull('revoked_at')
            ->first();

        if ($grant === null) {
            return response()->json(['message' => 'This token is not authorized for the installation.'], 403);
        }

        if ($installation->disconnected_at !== null) {
            return response()->json(['message' => 'The installation has been disconnected.'], 403);
        }

        if (! $installation->is_enabled) {
            return response()->json(['message' => 'The installation is disabled.'], 403);
        }

        $grant->forceFill(['last_used_at' => now()])->save();

        $request->attributes->set('installation', $installation);
        $request->attributes->set('installation_grant', $grant);

        return $next($request);
    }
}
