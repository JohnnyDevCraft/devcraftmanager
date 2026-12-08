<?php

use App\Models\Installation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Support\PkceAuthorization;
use Tests\TestCase;

beforeEach(function () {
    $this->artisan('passport:keys', ['--force' => true]);
});

/**
 * Call the list_systems MCP tool with a bearer token.
 */
function callListSystems(TestCase $test, string $accessToken): TestResponse
{
    $test->flushHeaders();
    auth()->forgetGuards();

    return $test->withHeader('Authorization', 'Bearer '.$accessToken)->postJson('/mcp', [
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'tools/call',
        'params' => ['name' => 'list_systems', 'arguments' => []],
    ]);
}

test('a dynamically registered mcp client signs in a uuid user, calls a read tool and refreshes', function () {
    $user = User::factory()->create();
    $installation = Installation::factory()->online()->create(['owner_user_id' => $user->id]);
    $redirectUri = 'http://127.0.0.1:61234/oauth/callback';

    $registration = $this->postJson('/oauth/register', [
        'client_name' => 'MCP Test Client',
        'redirect_uris' => [$redirectUri],
    ])->assertCreated();

    $clientId = $registration->json('client_id');

    $tokens = PkceAuthorization::authorizeAndExchange($this, $user, $clientId, $redirectUri, 'mcp:read');

    expect(DB::table('oauth_access_tokens')->pluck('user_id')->all())->toBe([$user->id]);

    callListSystems($this, $tokens->json('access_token'))
        ->assertOk()
        ->assertSee($installation->id)
        ->assertDontSee('requires the [mcp:read] scope');

    $this->flushHeaders();
    auth()->forgetGuards();

    $refreshed = $this->postJson('/oauth/token', [
        'grant_type' => 'refresh_token',
        'client_id' => $clientId,
        'refresh_token' => $tokens->json('refresh_token'),
    ])->assertOk();

    callListSystems($this, $refreshed->json('access_token'))
        ->assertOk()
        ->assertSee($installation->id);
});
