<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;

/**
 * One per-user limit shared by every path that resends a verification email
 * (the notice page and the profile page), so a script cannot double its rate
 * by alternating between them.
 */
class VerificationResendThrottle
{
    public const int PER_MINUTE = 6;

    public const int PER_DAY = 20;

    /**
     * Whether the user has used up either the per-minute or the per-day allowance.
     */
    public function tooManyAttempts(User $user): bool
    {
        foreach ($this->windows($user) as $key => [$maxAttempts]) {
            if (RateLimiter::tooManyAttempts($key, $maxAttempts)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Seconds until the user may resend again.
     */
    public function availableIn(User $user): int
    {
        $seconds = 0;

        foreach ($this->windows($user) as $key => [$maxAttempts]) {
            if (RateLimiter::tooManyAttempts($key, $maxAttempts)) {
                $seconds = max($seconds, RateLimiter::availableIn($key));
            }
        }

        return $seconds;
    }

    /**
     * Count one resend against both allowances.
     */
    public function hit(User $user): void
    {
        foreach ($this->windows($user) as $key => [, $decaySeconds]) {
            RateLimiter::hit($key, $decaySeconds);
        }
    }

    /**
     * @return array<string, array{int, int}> Rate limiter key => [max attempts, decay seconds].
     */
    private function windows(User $user): array
    {
        return [
            'verification-resend:'.$user->getKey() => [self::PER_MINUTE, 60],
            'verification-resend-daily:'.$user->getKey() => [self::PER_DAY, 86400],
        ];
    }
}
