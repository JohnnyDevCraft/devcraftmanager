<?php

use App\Models\User;
use App\Notifications\QueuedVerifyEmail;
use Illuminate\Auth\Events\Verified;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Http\Request;
use Illuminate\Mail\Transport\ResendTransport;
use Illuminate\Notifications\Events\NotificationSkipped;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\Support\FakeResendTransporter;

/**
 * Register a user through the real Fortify route with the database queue active.
 */
function registerUserOnDatabaseQueue(): User
{
    config(['queue.default' => 'database']);

    test()->post(route('register.store'), [
        'name' => 'Queue Tester',
        'email' => 'queue-tester@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertSessionHasNoErrors();

    return User::where('email', 'queue-tester@example.com')->firstOrFail();
}

/**
 * Run one pass of a database queue worker in this process.
 */
function runQueueWorkerOnce(): void
{
    test()->artisan('queue:work', ['connection' => 'database', '--once' => true, '--sleep' => 0])
        ->assertSuccessful();
}

/**
 * Make the console URL root match a production APP_URL, as SetRequestForConsole does for a real worker.
 */
function useWorkerAppUrl(string $appUrl): void
{
    config(['app.url' => $appUrl]);
    $request = Request::create($appUrl);
    app()->instance('request', $request);
    URL::setRequest($request);
}

test('the resend mailer resolves to the native resend transport', function () {
    config([
        'mail.default' => 'resend',
        'services.resend.key' => 're_test_fake_key_do_not_use',
    ]);

    expect(Mail::mailer('resend')->getSymfonyTransport())->toBeInstanceOf(ResendTransport::class);
});

test('the verification notification is queued after commit with the delivery policy', function () {
    $notification = new QueuedVerifyEmail('00000000-0000-0000-0000-000000000000');

    expect($notification)
        ->toBeInstanceOf(ShouldQueue::class)
        ->toBeInstanceOf(ShouldQueueAfterCommit::class)
        ->and($notification->tries)->toBe(3)
        ->and($notification->backoff)->toBe([10, 60])
        ->and($notification->timeout)->toBe(30)
        ->and($notification->timeout)->toBeLessThan(config('queue.connections.database.retry_after'));
});

test('registration puts one verification job on the database queue without the address or signed link', function () {
    $user = registerUserOnDatabaseQueue();

    $jobs = DB::table('jobs')->get();
    expect($jobs)->toHaveCount(1);

    $payload = $jobs->first()->payload;
    $decoded = json_decode($payload, true);
    expect($decoded['displayName'])->toBe(QueuedVerifyEmail::class)
        ->and($decoded['data']['commandName'])->toBe(SendQueuedNotifications::class)
        ->and($payload)->not->toContain($user->email)
        ->and($payload)->not->toContain('signature=');
});

test('the worker skips the email when the user verified before it ran', function () {
    Event::fake([NotificationSkipped::class]);
    $user = registerUserOnDatabaseQueue();
    $user->markEmailAsVerified();

    runQueueWorkerOnce();

    expect(Mail::mailer('array')->getSymfonyTransport()->messages())->toHaveCount(0);
    Event::assertDispatched(NotificationSkipped::class);
    $this->assertDatabaseCount('jobs', 0);
    $this->assertDatabaseCount('failed_jobs', 0);
});

test('the worker drops the job when the user was deleted before it ran', function () {
    $user = registerUserOnDatabaseQueue();
    $user->delete();

    runQueueWorkerOnce();

    expect(Mail::mailer('array')->getSymfonyTransport()->messages())->toHaveCount(0);
    $this->assertDatabaseCount('jobs', 0);
    $this->assertDatabaseCount('failed_jobs', 0);
});

test('a worker delivers the verification email through resend with an https signed link', function () {
    $resend = FakeResendTransporter::install();
    $user = registerUserOnDatabaseQueue();
    useWorkerAppUrl('https://manager.example.test');

    runQueueWorkerOnce();

    expect($resend->requestCount())->toBe(1)
        ->and($resend->sentEmails())->toHaveCount(1);
    $email = $resend->sentEmails()[0];
    expect($email['to'])->toBe([$user->email])
        ->and($email['from'])->toContain(config('mail.from.address'))
        ->and($resend->sentVerificationUrl())->toStartWith("https://manager.example.test/email/verify/{$user->id}/".sha1($user->email).'?expires=')
        ->and($resend->sentVerificationUrl())->toContain('&signature=');
    $this->assertDatabaseCount('jobs', 0);
});

test('the link from the sent email verifies the intended account', function () {
    $resend = FakeResendTransporter::install();
    $user = registerUserOnDatabaseQueue();
    useWorkerAppUrl('https://manager.example.test');
    runQueueWorkerOnce();
    Event::fake([Verified::class]);

    $response = $this->actingAs($user)->get($resend->sentVerificationUrl());

    $response->assertRedirect(route('dashboard', absolute: false).'?verified=1');
    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
    Event::assertDispatched(Verified::class);
});

/**
 * Run the worker until the verification job has used all three attempts against a failing provider.
 */
function exhaustVerificationAttempts(): void
{
    runQueueWorkerOnce();
    test()->travel(10)->seconds();
    runQueueWorkerOnce();
    test()->travel(60)->seconds();
    runQueueWorkerOnce();
}

test('a failed send is retried after 10 then 60 seconds', function () {
    FakeResendTransporter::install()->failNext(3);
    registerUserOnDatabaseQueue();
    $this->freezeTime();

    runQueueWorkerOnce();

    $job = DB::table('jobs')->sole();
    expect($job->attempts)->toBe(1)
        ->and($job->available_at)->toBe(now()->addSeconds(10)->getTimestamp());

    $this->travel(10)->seconds();
    runQueueWorkerOnce();

    $job = DB::table('jobs')->sole();
    expect($job->attempts)->toBe(2)
        ->and($job->available_at)->toBe(now()->addSeconds(60)->getTimestamp());
});

test('the third failure moves the job to failed jobs and logs one sanitized entry', function () {
    FakeResendTransporter::install()->failNext(3);
    $user = registerUserOnDatabaseQueue();
    $jobUuid = json_decode(DB::table('jobs')->sole()->payload, true)['uuid'];
    $this->freezeTime();
    Log::spy();

    exhaustVerificationAttempts();

    $this->assertDatabaseCount('jobs', 0);
    $this->assertDatabaseHas('failed_jobs', ['uuid' => $jobUuid]);
    $this->assertDatabaseCount('failed_jobs', 1);
    Log::shouldHaveReceived('error')
        ->with('Verification email failed permanently', [
            'user_id' => $user->id,
            'notification' => QueuedVerifyEmail::class,
            'exception' => TransportException::class,
            'provider_error_type' => 'application_error',
            'provider_status' => 500,
        ])
        ->once();
});

test('a failed verification job can be retried from failed jobs', function () {
    $resend = FakeResendTransporter::install()->failNext(3);
    $user = registerUserOnDatabaseQueue();
    $jobUuid = json_decode(DB::table('jobs')->sole()->payload, true)['uuid'];
    $this->freezeTime();
    exhaustVerificationAttempts();

    $this->artisan('queue:retry', ['id' => [$jobUuid]])->assertSuccessful();
    runQueueWorkerOnce();

    expect($resend->sentEmails())->toHaveCount(1)
        ->and($resend->sentEmails()[0]['to'])->toBe([$user->email]);
    $this->assertDatabaseCount('failed_jobs', 0);
    $this->assertDatabaseCount('jobs', 0);
    expect($user->fresh()->hasVerifiedEmail())->toBeFalse();
});

test('a permanent failure leaks no key, signed link or address', function () {
    $resend = FakeResendTransporter::install();
    $user = registerUserOnDatabaseQueue();
    $resend->failNext(3, 'validation_error', 422, "Invalid `to` field: {$user->email}");
    $this->freezeTime();
    $failureContext = null;
    Log::spy();
    Log::shouldReceive('error')
        ->with('Verification email failed permanently', Mockery::capture($failureContext));

    exhaustVerificationAttempts();

    expect($failureContext)->toBeArray();
    $failedJob = DB::table('failed_jobs')->sole();
    $loggedContext = json_encode($failureContext, JSON_THROW_ON_ERROR);
    foreach ([$loggedContext, $failedJob->payload, $failedJob->exception] as $recorded) {
        expect($recorded)
            ->not->toContain(FakeResendTransporter::API_KEY)
            ->not->toContain('signature=');
    }
    expect($loggedContext)->not->toContain($user->email);
});
