<?php

use Laravel\Passport\Client;
use Laravel\Passport\Database\Factories\ClientFactory;

const DESKTOP_REDIRECT_URI = 'http://127.0.0.1:53682/callback';

/**
 * Create a public PKCE client with the fixed desktop redirect and point the
 * discovery configuration at it.
 *
 * @param  array<string, mixed>  $attributes
 */
function configureDesktopClient(array $attributes = []): Client
{
    $client = ClientFactory::new()->asPublic()->create(array_merge([
        'name' => 'DevCraft Desktop',
        'redirect_uris' => [DESKTOP_REDIRECT_URI],
        'grant_types' => ['authorization_code', 'refresh_token'],
    ], $attributes));

    config()->set('devcraft.desktop_client.client_id', $client->id);

    return $client;
}

beforeEach(function () {
    config()->set('app.url', 'https://manager.example.test');
});

test('returns configured public client', function () {
    $client = configureDesktopClient();

    $this->getJson('/api/v1/oauth/desktop-client')
        ->assertOk()
        ->assertExactJson([
            'client_id' => $client->id,
            'authorize_url' => 'https://manager.example.test/oauth/authorize',
            'token_url' => 'https://manager.example.test/oauth/token',
            'redirect_uri' => DESKTOP_REDIRECT_URI,
            'scopes' => ['sync'],
            'pkce' => 'S256',
            'protocol_version' => '1',
            'capabilities' => ['local-only-projects', 'sync-inventory'],
        ]);
});

test('is unauthenticated and throttled', function () {
    configureDesktopClient();
    config()->set('devcraft.desktop_client.requests_per_minute', 3);

    foreach (range(1, 3) as $attempt) {
        $this->getJson('/api/v1/oauth/desktop-client')->assertOk();
    }

    $this->getJson('/api/v1/oauth/desktop-client')->assertTooManyRequests();
});

test('hides confidential or misconfigured clients', function (Closure $arrange) {
    $arrange();

    $this->getJson('/api/v1/oauth/desktop-client')
        ->assertNotFound()
        ->assertExactJson(['message' => 'Desktop client is not configured.']);
})->with([
    'no client configured' => [fn () => config()->set('devcraft.desktop_client.client_id', null)],
    'unknown client id' => [fn () => config()->set('devcraft.desktop_client.client_id', '00000000-0000-0000-0000-000000000000')],
    'confidential client' => [fn () => configureDesktopClient(['secret' => 'a-client-secret'])],
    'revoked client' => [fn () => configureDesktopClient(['revoked' => true])],
    'wrong redirect' => [fn () => configureDesktopClient(['redirect_uris' => ['http://127.0.0.1:9999/callback']])],
    'extra redirect' => [fn () => configureDesktopClient(['redirect_uris' => [DESKTOP_REDIRECT_URI, 'https://evil.example/callback']])],
]);

test('never exposes secrets or other clients', function () {
    $other = ClientFactory::new()->create(['name' => 'Some Confidential Client']);
    $desktop = configureDesktopClient();

    $response = $this->getJson('/api/v1/oauth/desktop-client')->assertOk();

    expect(array_keys($response->json()))->toEqualCanonicalizing([
        'client_id', 'authorize_url', 'token_url', 'redirect_uri', 'scopes', 'pkce', 'protocol_version', 'capabilities',
    ]);

    $body = $response->getContent();

    expect($body)->not->toContain('secret')
        ->and($body)->not->toContain($other->id)
        ->and($body)->not->toContain('Some Confidential Client')
        ->and($body)->not->toContain('DevCraft Desktop')
        ->and($response->json('client_id'))->toBe($desktop->id);
});

test('capabilities reflect config', function () {
    configureDesktopClient();

    $this->getJson('/api/v1/oauth/desktop-client')
        ->assertOk()
        ->assertJsonPath('capabilities', ['local-only-projects', 'sync-inventory']);

    $clientId = config('devcraft.desktop_client.client_id');

    try {
        $_ENV['DEVCRAFT_SYNC_CAPABILITIES'] = $_SERVER['DEVCRAFT_SYNC_CAPABILITIES'] = ' safe-full-sync , ';
        config()->set('devcraft', require config_path('devcraft.php'));
    } finally {
        unset($_ENV['DEVCRAFT_SYNC_CAPABILITIES'], $_SERVER['DEVCRAFT_SYNC_CAPABILITIES']);
    }

    config()->set('devcraft.desktop_client.client_id', $clientId);

    $this->getJson('/api/v1/oauth/desktop-client')
        ->assertOk()
        ->assertJsonPath('capabilities', ['local-only-projects', 'sync-inventory', 'safe-full-sync']);
});

test('configured capabilities that repeat built-in ones are not duplicated', function () {
    configureDesktopClient();
    config()->set('devcraft.desktop_client.capabilities', ['sync-inventory', 'safe-full-sync', 'local-only-projects']);

    $this->getJson('/api/v1/oauth/desktop-client')
        ->assertOk()
        ->assertJsonPath('capabilities', ['local-only-projects', 'sync-inventory', 'safe-full-sync']);
});
