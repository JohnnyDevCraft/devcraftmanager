<?php

namespace App\Http\Controllers\Auth;

use App\Support\VerificationResendThrottle;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Laravel\Fortify\Http\Controllers\EmailVerificationNotificationController as FortifyEmailVerificationNotificationController;

/**
 * Fortify's notice-page resend, counted against the same per-user limit as the
 * profile page resend.
 */
class EmailVerificationNotificationController extends FortifyEmailVerificationNotificationController
{
    public function __construct(private readonly VerificationResendThrottle $throttle) {}

    /**
     * Send a new email verification notification unless the user is over the shared limit.
     *
     * @throws ThrottleRequestsException
     */
    public function store(Request $request): mixed
    {
        $user = $request->user();

        if (! $user->hasVerifiedEmail()) {
            if ($this->throttle->tooManyAttempts($user)) {
                throw new ThrottleRequestsException('Too Many Attempts.', headers: [
                    'Retry-After' => $this->throttle->availableIn($user),
                ]);
            }

            $this->throttle->hit($user);
        }

        return parent::store($request);
    }
}
