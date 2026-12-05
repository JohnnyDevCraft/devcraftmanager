<?php

use App\Models\User;
use App\Notifications\QueuedVerifyEmail;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Mail\Transport\ResendTransport;
use Illuminate\Notifications\Events\NotificationSkipped;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;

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
