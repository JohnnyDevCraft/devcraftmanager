<?php

use App\Models\Installation;
use App\Models\InstallationOauthGrant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Passport\Bridge\DeviceCodeRepository;
use Laravel\Passport\ClientRepository;
use Laravel\Passport\Database\Factories\ClientFactory;
use Tests\Support\FakeDevCraftInstallation;
use Tests\Support\PkceAuthorization;

beforeEach(function () {
    $this->artisan('passport:keys', ['--force' => true]);
});

test('the desktop app completes authorization code with pkce and refreshes tokens', function () {
    $user = User::factory()->create();

    $client = ClientFactory::new()->asPublic()->create([
        'redirect_uris' => ['http://127.0.0.1:53682/callback'],
        'grant_types' => ['authorization_code', 'refresh_token'],
    ]);

    $verifier = Str::random(64);
    $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
    $state = Str::random(32);

    // 1. The system browser opens the authorization prompt.
    $authorize = $this->actingAs($user)->get('/oauth/authorize?'.http_build_query([
        'client_id' => $client->id,
        'redirect_uri' => 'http://127.0.0.1:53682/callback',
        'response_type' => 'code',
        'scope' => 'sync mcp:read mcp:write',
        'state' => $state,
        'code_challenge' => $challenge,
        'code_challenge_method' => 'S256',
    ]));

    $authorize->assertOk();
    $authToken = $authorize->viewData('authToken');

    // 2. The user approves the authorization request.
    $approve = $this->actingAs($user)->post('/oauth/authorize', [
        'state' => $state,
        'client_id' => $client->id,
        'auth_token' => $authToken,
    ]);

    $approve->assertRedirect();
    parse_str(parse_url($approve->headers->get('Location'), PHP_URL_QUERY), $query);

    expect($query)->toHaveKey('code')
        ->and($query['state'])->toBe($state);

    // 3. The DevCraft service exchanges the code using the PKCE verifier.
    $tokens = $this->postJson('/oauth/token', [
        'grant_type' => 'authorization_code',
        'client_id' => $client->id,
        'redirect_uri' => 'http://127.0.0.1:53682/callback',
        'code' => $query['code'],
        'code_verifier' => $verifier,
    ]);

    $tokens->assertOk()
        ->assertJsonStructure(['access_token', 'refresh_token', 'expires_in', 'token_type']);

    // 4. The access token authenticates API requests.
    $this->flushHeaders();
    auth()->forgetGuards();

    $this->withHeader('Authorization', 'Bearer '.$tokens->json('access_token'))
        ->postJson('/api/v1/installations/register', [
            'installation_key' => (string) Str::uuid(),
            'name' => 'OAuth Test Install',
            'hostname' => 'oauth.local',
        ])
        ->assertCreated();

    // 5. The service refreshes its credentials independently of the UI.
    $refreshed = $this->postJson('/oauth/token', [
        'grant_type' => 'refresh_token',
        'client_id' => $client->id,
        'refresh_token' => $tokens->json('refresh_token'),
    ]);

    $refreshed->assertOk();
    expect($refreshed->json('access_token'))->not->toBe($tokens->json('access_token'));

    // 6. The refreshed token still works against the API: the installation
    // binding survives token refreshes because the client id is stable.
    auth()->forgetGuards();

    $this->withHeader('Authorization', 'Bearer '.$refreshed->json('access_token'))
        ->getJson('/api/v1/sync/cursors', [
            'X-Installation-Key' => Installation::sole()->installation_key,
        ])
        ->assertOk();
});

test('revoked grants block api access even with a live token', function () {
    $user = User::factory()->create();

    $client = ClientFactory::new()->asPublic()->create([
        'redirect_uris' => ['http://127.0.0.1:53682/callback'],
        'grant_types' => ['authorization_code', 'refresh_token'],
    ]);

    $verifier = Str::random(64);
    $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');

    $authorize = $this->actingAs($user)->get('/oauth/authorize?'.http_build_query([
        'client_id' => $client->id,
        'redirect_uri' => 'http://127.0.0.1:53682/callback',
        'response_type' => 'code',
        'scope' => 'sync',
        'state' => 'st',
        'code_challenge' => $challenge,
        'code_challenge_method' => 'S256',
    ]));

    $approve = $this->actingAs($user)->post('/oauth/authorize', [
        'state' => 'st',
        'client_id' => $client->id,
        'auth_token' => $authorize->viewData('authToken'),
    ]);

    parse_str(parse_url($approve->headers->get('Location'), PHP_URL_QUERY), $query);

    $tokens = $this->postJson('/oauth/token', [
        'grant_type' => 'authorization_code',
        'client_id' => $client->id,
        'redirect_uri' => 'http://127.0.0.1:53682/callback',
        'code' => $query['code'],
        'code_verifier' => $verifier,
    ]);

    auth()->forgetGuards();

    $key = (string) Str::uuid();

    $this->withHeader('Authorization', 'Bearer '.$tokens->json('access_token'))
        ->postJson('/api/v1/installations/register', [
            'installation_key' => $key,
            'name' => 'Revocation Test',
            'hostname' => 'revoke.local',
        ])->assertCreated();

    // Revoke the grant (e.g. from the dashboard).
    InstallationOauthGrant::query()->update(['revoked_at' => now()]);

    auth()->forgetGuards();

    $this->withHeader('Authorization', 'Bearer '.$tokens->json('access_token'))
        ->postJson('/api/v1/installations/heartbeat', [], ['X-Installation-Key' => $key])
        ->assertForbidden();
});

test('a uuid user completes the sync-only desktop flow, an incremental sync and a scoped refresh', function () {
    $user = User::factory()->create();

    $client = ClientFactory::new()->asPublic()->create([
        'redirect_uris' => ['http://127.0.0.1:53682/callback'],
        'grant_types' => ['authorization_code', 'refresh_token'],
    ]);

    $tokens = PkceAuthorization::authorizeAndExchange($this, $user, $client->id, 'http://127.0.0.1:53682/callback', 'sync');

    expect(DB::table('oauth_auth_codes')->pluck('user_id')->all())->toBe([$user->id])
        ->and(DB::table('oauth_access_tokens')->pluck('user_id')->all())->toBe([$user->id]);

    $this->flushHeaders();
    auth()->forgetGuards();

    $installationKey = (string) Str::uuid();
    $headers = ['Authorization' => 'Bearer '.$tokens->json('access_token'), 'X-Installation-Key' => $installationKey];

    $this->withHeaders($headers)->postJson('/api/v1/installations/register', [
        'installation_key' => $installationKey,
        'name' => 'UUID Sync Install',
        'hostname' => 'uuid.local',
    ])->assertCreated();

    // SDLC runs incremental synchronization sessions after registering.
    $records = [[
        'source_id' => (string) Str::uuid(),
        'source_revision' => 1,
        'deleted' => false,
        'data' => FakeDevCraftInstallation::workItemData(137),
    ]];

    $session = $this->withHeaders($headers)->postJson('/api/v1/sync/sessions', [
        'client_request_id' => (string) Str::uuid(),
        'sync_type' => 'Incremental',
        'source_epoch' => (string) Str::uuid(),
    ])->assertSuccessful();

    $sessionId = $session->json('data.id');

    $this->withHeaders($headers)->putJson("/api/v1/sync/sessions/{$sessionId}/batches/1", [
        'entity_type' => 'work_items',
        'payload_hash' => FakeDevCraftInstallation::hashRecords($records),
        'records' => $records,
    ])->assertSuccessful();

    $this->withHeaders($headers)->postJson("/api/v1/sync/sessions/{$sessionId}/complete")->assertSuccessful();

    // SDLC sends the scope again when it refreshes.
    $this->flushHeaders();
    auth()->forgetGuards();

    $refreshed = $this->postJson('/oauth/token', [
        'grant_type' => 'refresh_token',
        'client_id' => $client->id,
        'refresh_token' => $tokens->json('refresh_token'),
        'scope' => 'sync',
    ])->assertOk();

    expect(DB::table('oauth_access_tokens')->count())->toBe(2)
        ->and(DB::table('oauth_access_tokens')->distinct()->pluck('user_id')->all())->toBe([$user->id]);

    auth()->forgetGuards();

    $this->withHeaders([...$headers, 'Authorization' => 'Bearer '.$refreshed->json('access_token')])
        ->getJson('/api/v1/sync/cursors')
        ->assertOk();
});

test('a client owned by a uuid user stores the owner id', function () {
    $user = User::factory()->create();

    $client = app(ClientRepository::class)->createAuthorizationCodeGrantClient(
        name: 'Owned Client',
        redirectUris: ['http://127.0.0.1:53682/callback'],
        confidential: false,
        user: $user,
    );

    expect(DB::table('oauth_clients')->where('id', $client->id)->value('owner_id'))->toBe($user->id)
        ->and($user->oauthApps()->pluck('id')->all())->toBe([$client->id]);
});

test('an approved device code stores the uuid user and issues a token for it', function () {
    $user = User::factory()->create();

    $client = app(ClientRepository::class)->createDeviceAuthorizationGrantClient('Device Client', confidential: false);

    $deviceCode = $this->postJson('/oauth/device/code', [
        'client_id' => $client->id,
        'scope' => 'sync',
    ])->assertOk();

    // The browser approval screens are not set up, so approve through
    // Passport's device code repository as its approval controller does.
    $repository = app(DeviceCodeRepository::class);
    $entity = $repository->getDeviceCodeEntityByUserCode($deviceCode->json('user_code'));
    $entity->setUserIdentifier($user->id);
    $entity->setUserApproved(true);
    $repository->persistDeviceCode($entity);

    expect(DB::table('oauth_device_codes')->value('user_id'))->toBe($user->id);

    $this->postJson('/oauth/token', [
        'grant_type' => 'urn:ietf:params:oauth:grant-type:device_code',
        'client_id' => $client->id,
        'device_code' => $deviceCode->json('device_code'),
    ])->assertOk()->assertJsonStructure(['access_token', 'refresh_token']);

    expect(DB::table('oauth_access_tokens')->pluck('user_id')->all())->toBe([$user->id]);
});
