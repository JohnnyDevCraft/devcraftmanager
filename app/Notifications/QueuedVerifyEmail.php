<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;

/**
 * The framework verification email, delivered by a queue worker after the
 * surrounding database transaction commits. The signed link is built when the
 * job runs, so it carries the worker's APP_URL and a fresh expiry.
 */
class QueuedVerifyEmail extends VerifyEmail implements ShouldQueueAfterCommit
{
    use Queueable;

    /**
     * The number of times the job may be attempted.
     */
    public int $tries = 3;

    /**
     * The number of seconds the job may run; it must stay below the queue's retry_after.
     */
    public int $timeout = 30;

    /**
     * The seconds to wait before each retry.
     *
     * @var list<int>
     */
    public array $backoff = [10, 60];

    public function __construct(public readonly string $userId) {}

    /**
     * Skip the email when the user verified their address before the worker ran.
     */
    public function shouldSend(object $notifiable, string $channel): bool
    {
        return ! ($notifiable instanceof MustVerifyEmail && $notifiable->hasVerifiedEmail());
    }
}
