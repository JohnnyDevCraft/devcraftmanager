<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Support\Facades\Log;
use Throwable;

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

    /**
     * Record a permanent delivery failure with enough context to act on it.
     *
     * The provider's message is deliberately left out because it can contain an
     * address or domain; only its error type and HTTP status are kept.
     */
    public function failed(?Throwable $exception): void
    {
        $providerError = $exception?->getPrevious();

        Log::error('Verification email failed permanently', [
            'user_id' => $this->userId,
            'notification' => static::class,
            'exception' => $exception === null ? null : $exception::class,
            'provider_error_type' => $providerError !== null && method_exists($providerError, 'getErrorType') ? $providerError->getErrorType() : null,
            'provider_status' => $providerError !== null && method_exists($providerError, 'getErrorCode') ? $providerError->getErrorCode() : null,
        ]);
    }
}
