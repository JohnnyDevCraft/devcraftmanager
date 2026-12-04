<?php

use App\Models\AuditLog;
use App\Models\Installation;
use App\Models\InstallationOauthGrant;
use App\Models\InstallationUser;
use App\Models\User;
use Laravel\Passport\Passport;
use Tests\Support\FakeDevCraftInstallation;

test('an installation can register and is bound to the oauth client', function () {
    $fake = new FakeDevCraftInstallation($this);

    $fake->register()
        ->assertCreated()
        ->assertJsonPath('data.installation_key', $fake->installationKey)
        ->assertJsonPath('data.name', 'Test DevCraft');

    $installation = Installation::query()->where('installation_key', $fake->installationKey)->sole();

    expect($installation->owner_user_id)->toBe($fake->user->id);

    expect(InstallationUser::query()
        ->where('installation_id', $installation->id)
        ->where('user_id', $fake->user->id)
        ->where('role', 'Owner')
        ->exists())->toBeTrue();

    $grant = InstallationOauthGrant::query()->where('installation_id', $installation->id)->sole();
    expect($grant->oauth_client_id)->toBe($fake->client->id)
        ->and($grant->revoked_at)->toBeNull();

    expect(AuditLog::query()->where('action', 'installation.registered')->exists())->toBeTrue();
});

test('re-registering the same installation key updates instead of duplicating', function () {
    $fake = new FakeDevCraftInstallation($this);

    $fake->register()->assertCreated();
    $fake->register(['name' => 'Renamed DevCraft'])->assertOk();

    expect(Installation::query()->where('installation_key', $fake->installationKey)->count())->toBe(1)
        ->and(Installation::query()->where('installation_key', $fake->installationKey)->sole()->name)
        ->toBe('Renamed DevCraft');
});

test('an installation key registered to another account is rejected', function () {
    $first = new FakeDevCraftInstallation($this);
    $first->register()->assertCreated();

    $second = new FakeDevCraftInstallation($this);
    $second->installationKey = $first->installationKey;

    $second->register()->assertForbidden();
});

test('registration requires the sync scope', function () {
    $fake = new FakeDevCraftInstallation($this);
    $fake->authenticate(['mcp:read']);

    $this->postJson('/api/v1/installations/register', [
        'installation_key' => $fake->installationKey,
        'name' => 'Nope',
        'hostname' => 'nope.local',
    ])->assertForbidden();
});

test('bound endpoints require the installation key header', function () {
    $fake = new FakeDevCraftInstallation($this);
    $fake->register()->assertCreated();

    $fake->authenticate();
    $this->postJson('/api/v1/installations/heartbeat', [])->assertStatus(400);
});

test('a token from a different oauth client cannot act for the installation', function () {
    $fake = new FakeDevCraftInstallation($this);
    $fake->register()->assertCreated();

    $other = new FakeDevCraftInstallation($this, $fake->user);
    Passport::actingAs($fake->user, ['sync'], 'api', $other->client);

    $this->postJson('/api/v1/installations/heartbeat', [], $fake->headers())->assertForbidden();
});

test('a different user cannot act for someone elses installation', function () {
    $fake = new FakeDevCraftInstallation($this);
    $fake->register()->assertCreated();

    $intruder = new FakeDevCraftInstallation($this);
    Passport::actingAs($intruder->user, ['sync'], 'api', $intruder->client);

    $this->postJson('/api/v1/installations/heartbeat', [], $fake->headers())->assertForbidden();
});

test('heartbeat updates liveness and aggregate counters', function () {
    $fake = new FakeDevCraftInstallation($this);
    $fake->register()->assertCreated();

    $fake->heartbeat(['active_work_count' => 3, 'active_agent_count' => 1])
        ->assertOk()
        ->assertJsonPath('status', 'Online')
        ->assertJsonPath('pending_directives', 0);

    $installation = Installation::query()->where('installation_key', $fake->installationKey)->sole();

    expect($installation->last_heartbeat_at)->not->toBeNull()
        ->and($installation->active_work_count)->toBe(3)
        ->and($installation->active_agent_count)->toBe(1);
});

test('disconnect revokes the grant and blocks further requests', function () {
    $fake = new FakeDevCraftInstallation($this);
    $fake->register()->assertCreated();

    $fake->disconnect()->assertOk();

    $installation = Installation::query()->where('installation_key', $fake->installationKey)->sole();
    expect($installation->disconnected_at)->not->toBeNull();

    expect(InstallationOauthGrant::query()
        ->where('installation_id', $installation->id)
        ->whereNull('revoked_at')
        ->exists())->toBeFalse();

    $fake->heartbeat()->assertForbidden();
});

test('re-registering after a disconnect restores access', function () {
    $fake = new FakeDevCraftInstallation($this);
    $fake->register()->assertCreated();
    $fake->disconnect()->assertOk();

    $fake->register()->assertOk();
    $fake->heartbeat()->assertOk();
});

test('two installations for the same user remain isolated by key', function () {
    $user = User::factory()->create();

    $first = new FakeDevCraftInstallation($this, $user);
    $first->register()->assertCreated();

    $second = new FakeDevCraftInstallation($this, $user);
    $second->register()->assertCreated();

    expect(Installation::query()->count())->toBe(2);

    // The first client's token cannot act for the second installation.
    Passport::actingAs($user, ['sync'], 'api', $first->client);
    $this->postJson('/api/v1/installations/heartbeat', [], $second->headers())->assertForbidden();
});
