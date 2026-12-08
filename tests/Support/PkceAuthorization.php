<?php

namespace Tests\Support;

use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Drives Passport's real authorization code flow with PKCE S256, the way a
 * public client (DevCraft SDLC or an MCP client) does: open the prompt as a
 * signed-in user, approve it, and exchange the code for tokens.
 */
final class PkceAuthorization
{
    /**
     * Approve an authorization request and exchange the code for tokens.
     */
    public static function authorizeAndExchange(TestCase $test, User $user, string $clientId, string $redirectUri, string $scope): TestResponse
    {
        $verifier = Str::random(64);
        $state = Str::random(32);

        $authorize = $test->actingAs($user)->get('/oauth/authorize?'.http_build_query([
            'client_id' => $clientId,
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'scope' => $scope,
            'state' => $state,
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
        ]));

        $authorize->assertOk();

        $approve = $test->actingAs($user)->post('/oauth/authorize', [
            'state' => $state,
            'client_id' => $clientId,
            'auth_token' => $authorize->viewData('authToken'),
        ]);

        $approve->assertRedirect();

        $location = (string) $approve->headers->get('Location');
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

        expect($location)->toStartWith($redirectUri)
            ->and($query)->toHaveKey('code')
            ->and($query['state'] ?? null)->toBe($state);

        return $test->postJson('/oauth/token', [
            'grant_type' => 'authorization_code',
            'client_id' => $clientId,
            'redirect_uri' => $redirectUri,
            'code' => $query['code'],
            'code_verifier' => $verifier,
        ])->assertOk();
    }
}
