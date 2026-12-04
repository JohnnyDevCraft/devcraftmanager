<?php

namespace Tests\Support;

use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Passport\Client;
use Laravel\Passport\Database\Factories\ClientFactory;
use Laravel\Passport\Passport;
use Tests\TestCase;

/**
 * A simulated DevCraft SDLC installation driving the Manager API exactly the
 * way the real DevCraft Service would: register, heartbeat, open sync
 * sessions, upload batches, complete sessions, and process directives.
 */
class FakeDevCraftInstallation
{
    public User $user;

    public Client $client;

    public string $installationKey;

    public string $epoch;

    protected int $revision = 0;

    public function __construct(protected TestCase $test, ?User $user = null)
    {
        $this->user = $user ?? User::factory()->create();
        $this->client = ClientFactory::new()->asPublic()->create();
        $this->installationKey = (string) Str::uuid();
        $this->epoch = (string) Str::uuid();
    }

    /**
     * Authenticate subsequent requests as this installation's user + client.
     */
    public function authenticate(array $scopes = ['sync']): static
    {
        Passport::actingAs($this->user, $scopes, 'api', $this->client);

        return $this;
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    public function register(array $overrides = []): TestResponse
    {
        $this->authenticate();

        return $this->test->postJson('/api/v1/installations/register', [
            'installation_key' => $this->installationKey,
            'name' => 'Test DevCraft',
            'hostname' => 'devbox.local',
            'operating_system' => 'macOS',
            'devcraft_version' => '1.4.0',
            'service_version' => '1.4.0',
            'source_schema_version' => 7,
            'protocol_version' => '1',
            ...$overrides,
        ]);
    }

    /**
     * @return array<string, string>
     */
    public function headers(): array
    {
        return ['X-Installation-Key' => $this->installationKey];
    }

    public function heartbeat(array $payload = []): TestResponse
    {
        $this->authenticate();

        return $this->test->postJson('/api/v1/installations/heartbeat', $payload, $this->headers());
    }

    public function startSession(string $type = 'Full', ?string $clientRequestId = null, ?string $epoch = null): TestResponse
    {
        $this->authenticate();

        return $this->test->postJson('/api/v1/sync/sessions', [
            'client_request_id' => $clientRequestId ?? (string) Str::uuid(),
            'sync_type' => $type,
            'source_epoch' => $epoch ?? $this->epoch,
        ], $this->headers());
    }

    /**
     * @param  array<int, array<string, mixed>>  $records
     */
    public function sendBatch(string $sessionId, int $batchNumber, string $entityType, array $records): TestResponse
    {
        $this->authenticate();

        return $this->test->putJson("/api/v1/sync/sessions/{$sessionId}/batches/{$batchNumber}", [
            'entity_type' => $entityType,
            'payload_hash' => static::hashRecords($records),
            'records' => $records,
        ], $this->headers());
    }

    public function completeSession(string $sessionId, array $payload = []): TestResponse
    {
        $this->authenticate();

        return $this->test->postJson("/api/v1/sync/sessions/{$sessionId}/complete", $payload, $this->headers());
    }

    /**
     * Register and run a full synchronization of the given entity batches.
     *
     * @param  array<string, array<int, array<string, mixed>>>  $entities  entity type => records
     */
    public function fullSync(array $entities, string $type = 'Full'): string
    {
        $session = $this->startSession($type);
        $session->assertSuccessful();
        $sessionId = $session->json('data.id');

        $batchNumber = 1;

        foreach ($entities as $entityType => $records) {
            $this->sendBatch($sessionId, $batchNumber++, $entityType, $records)->assertSuccessful();
        }

        $this->completeSession($sessionId)->assertSuccessful();

        return $sessionId;
    }

    public function pendingDirectives(): TestResponse
    {
        $this->authenticate();

        return $this->test->getJson('/api/v1/directives/pending', $this->headers());
    }

    public function acknowledgeDirective(string $directiveId): TestResponse
    {
        $this->authenticate();

        return $this->test->postJson("/api/v1/directives/{$directiveId}/acknowledge", [], $this->headers());
    }

    public function reportDirectiveEvent(string $directiveId, array $event): TestResponse
    {
        $this->authenticate();

        return $this->test->postJson("/api/v1/directives/{$directiveId}/events", $event, $this->headers());
    }

    public function disconnect(): TestResponse
    {
        $this->authenticate();

        return $this->test->postJson('/api/v1/installations/disconnect', [], $this->headers());
    }

    public function nextRevision(): int
    {
        return ++$this->revision;
    }

    /**
     * Build a synchronization record envelope.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function record(string $sourceId, array $data, ?int $revision = null, bool $deleted = false): array
    {
        return [
            'source_id' => $sourceId,
            'source_revision' => $revision ?? $this->nextRevision(),
            'deleted' => $deleted,
            'data' => $data,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $records
     */
    public static function hashRecords(array $records): string
    {
        return hash('sha256', json_encode($records));
    }

    /**
     * @return array<string, mixed>
     */
    public static function projectData(array $overrides = []): array
    {
        return [
            'name' => 'Demo Project',
            'description' => 'A demo project.',
            'remote_repo_url' => 'https://github.com/example/demo.git',
            'architecture' => '# Architecture',
            'discovery' => '# Discovery',
            'theme' => null,
            'design' => null,
            'standards' => '# Standards',
            'model' => '# Model',
            'governance' => '# Governance',
            ...$overrides,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function workItemData(int $number, array $overrides = []): array
    {
        return [
            'number' => $number,
            'name' => "Work item {$number}",
            'description' => 'Do the thing.',
            'acceptance_criteria' => 'It works.',
            'system' => 'AdHoc',
            'date_created' => now()->toIso8601String(),
            'status' => 'Ready',
            'automation_level' => 'Gated',
            ...$overrides,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function featureData(string $projectSourceId, string $workItemSourceId, array $overrides = []): array
    {
        return [
            'name' => 'Demo feature',
            'description' => 'Feature description.',
            'start_date' => now()->subDay()->toIso8601String(),
            'status' => 'Discovery',
            'project_source_id' => $projectSourceId,
            'work_item_source_id' => $workItemSourceId,
            'is_active' => true,
            'status_changed_at' => now()->subHour()->toIso8601String(),
            ...$overrides,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function featureDocData(string $featureSourceId, string $contents, array $overrides = []): array
    {
        return [
            'feature_source_id' => $featureSourceId,
            'type' => 'Spec',
            'file_name' => null,
            'contents' => $contents,
            'content_hash' => hash('sha256', $contents),
            ...$overrides,
        ];
    }
}
