<?php

use App\Models\User;
use App\Notifications\QueuedVerifyEmail;
use Illuminate\Auth\Events\Verified;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Laravel\Fortify\Features;
use Livewire\Livewire;

beforeEach(function () {
    $this->skipUnlessFortifyHas(Features::emailVerification());
});

/**
 * Build a standard verification link for the given user.
 */
function verificationUrlFor(User $user, int $minutes = 60): string
{
    return URL::temporarySignedRoute(
        'verification.verify',
        now()->addMinutes($minutes),
        ['id' => $user->id, 'hash' => sha1($user->email)],
    );
}

test('email verification screen can be rendered', function () {
    $user = User::factory()->unverified()->create();

    $response = $this->actingAs($user)->get(route('verification.notice'));

    $response->assertOk();
});

test('unverified users are redirected to the email verification prompt', function () {
    $user = User::factory()->unverified()->create();

    $response = $this->actingAs($user)->get(route('appearance.edit'));

    $response->assertRedirect(route('verification.notice'));
});

test('email can be verified', function () {
    $user = User::factory()->unverified()->create();

    Event::fake();

    $verificationUrl = URL::temporarySignedRoute(
        'verification.verify',
        now()->addMinutes(60),
        ['id' => $user->id, 'hash' => sha1($user->email)],
    );

    $response = $this->actingAs($user)->get($verificationUrl);

    Event::assertDispatched(Verified::class);

    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
    $response->assertRedirect(route('dashboard', absolute: false).'?verified=1');
});

test('email is not verified with invalid hash', function () {
    $user = User::factory()->unverified()->create();

    $verificationUrl = URL::temporarySignedRoute(
        'verification.verify',
        now()->addMinutes(60),
        ['id' => $user->id, 'hash' => sha1('wrong-email')],
    );

    $this->actingAs($user)->get($verificationUrl);

    expect($user->fresh()->hasVerifiedEmail())->toBeFalse();
});

test('already verified user visiting verification link is redirected without firing event again', function () {
    $user = User::factory()->create([
        'email_verified_at' => now(),
    ]);

    Event::fake();

    $verificationUrl = URL::temporarySignedRoute(
        'verification.verify',
        now()->addMinutes(60),
        ['id' => $user->id, 'hash' => sha1($user->email)],
    );

    $this->actingAs($user)->get($verificationUrl)
        ->assertRedirect(route('dashboard', absolute: false).'?verified=1');

    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
    Event::assertNotDispatched(Verified::class);
});

test('an unverified user can request a new verification email from the notice page', function () {
    $user = User::factory()->unverified()->create();
    Notification::fake();

    $response = $this->actingAs($user)
        ->from(route('verification.notice'))
        ->post(route('verification.send'));

    $response->assertRedirect(route('verification.notice'))
        ->assertSessionHas('status', 'verification-link-sent');
    Notification::assertSentToTimes($user, QueuedVerifyEmail::class, 1);
});

test('a verified user requesting a new verification email is redirected and sent nothing', function () {
    $user = User::factory()->create();
    Notification::fake();

    $response = $this->actingAs($user)->post(route('verification.send'));

    $response->assertRedirect(route('dashboard', absolute: false));
    Notification::assertNothingSent();
});

test('the notice page resend stays limited to six per minute', function () {
    $user = User::factory()->unverified()->create();
    Notification::fake();
    $this->actingAs($user);
    foreach (range(1, 6) as $attempt) {
        $this->post(route('verification.send'))->assertRedirect();
    }

    $response = $this->post(route('verification.send'));

    $response->assertTooManyRequests();
    Notification::assertSentToTimes($user, QueuedVerifyEmail::class, 6);
});

test('the notice page does not claim an email was just sent', function () {
    $user = User::factory()->unverified()->create();

    $response = $this->actingAs($user)->get(route('verification.notice'));

    $response->assertOk()
        ->assertSee('Please verify your email address by clicking the link in the verification email. If it has not arrived, you can request a new one below.')
        ->assertDontSee('just emailed');
});

test('the notice page says a requested verification email is on its way', function () {
    $user = User::factory()->unverified()->create();

    $response = $this->actingAs($user)
        ->withSession(['status' => 'verification-link-sent'])
        ->get(route('verification.notice'));

    $response->assertOk()
        ->assertSee('A new verification email is on its way. It can take a few minutes to arrive.')
        ->assertDontSee('has been sent');
});

test('an expired verification link is rejected', function () {
    $user = User::factory()->unverified()->create();
    $verificationUrl = verificationUrlFor($user);
    $this->travel(61)->minutes();

    $response = $this->actingAs($user)->get($verificationUrl);

    $response->assertForbidden();
    expect($user->fresh()->hasVerifiedEmail())->toBeFalse();
});

test('a verification link with a tampered signature or expiry is rejected', function (string $parameter, string $value) {
    $user = User::factory()->unverified()->create();
    $tamperedUrl = preg_replace("/{$parameter}=[^&]+/", "{$parameter}={$value}", verificationUrlFor($user));

    $response = $this->actingAs($user)->get($tamperedUrl);

    $response->assertForbidden();
    expect($user->fresh()->hasVerifiedEmail())->toBeFalse();
})->with([
    'signature' => ['signature', str_repeat('0', 64)],
    'expires' => ['expires', '4102444800'],
]);

test('a user cannot verify with another user\'s link', function () {
    $owner = User::factory()->unverified()->create();
    $otherUser = User::factory()->unverified()->create();

    $response = $this->actingAs($otherUser)->get(verificationUrlFor($owner));

    $response->assertForbidden();
    expect($owner->fresh()->hasVerifiedEmail())->toBeFalse()
        ->and($otherUser->fresh()->hasVerifiedEmail())->toBeFalse();
});

test('a link opened while signed out verifies the user after they log in', function () {
    $user = User::factory()->unverified()->create();
    $verificationUrl = verificationUrlFor($user);

    $this->get($verificationUrl)->assertRedirect(route('login'));
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect($verificationUrl);
    $response = $this->get($verificationUrl);

    $response->assertRedirect(route('dashboard', absolute: false).'?verified=1');
    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
});

test('unverified users are kept out of verified pages but can open their profile', function () {
    $user = User::factory()->unverified()->create();
    $this->actingAs($user);

    $this->get(route('dashboard'))->assertRedirect(route('verification.notice'));
    $this->get(route('security.edit'))->assertRedirect(route('verification.notice'));
    $this->get(route('profile.edit'))->assertOk();
});

test('the notice page and profile resends share one limit for each user', function () {
    $user = User::factory()->unverified()->create();
    Notification::fake();
    $this->actingAs($user);
    $profile = Livewire::test('pages::settings.profile');
    foreach (range(1, 3) as $attempt) {
        $profile->call('resendVerificationNotification')->assertHasNoErrors();
        $this->post(route('verification.send'))->assertRedirect();
    }

    $noticeResponse = $this->post(route('verification.send'));
    $profile->call('resendVerificationNotification');

    $noticeResponse->assertTooManyRequests();
    $profile->assertHasErrors('verification');
    Notification::assertSentToTimes($user, QueuedVerifyEmail::class, 6);
});

test('verification resends are capped at twenty a day for each user', function () {
    $user = User::factory()->unverified()->create();
    Notification::fake();
    $this->actingAs($user);
    foreach (range(1, 20) as $attempt) {
        if ($attempt % 6 === 1) {
            $this->travel(61)->seconds();
        }
        $this->post(route('verification.send'))->assertRedirect();
    }
    $this->travel(61)->seconds();

    $noticeResponse = $this->post(route('verification.send'));
    $profile = Livewire::test('pages::settings.profile')->call('resendVerificationNotification');

    $noticeResponse->assertTooManyRequests();
    $profile->assertHasErrors('verification');
    Notification::assertSentToTimes($user, QueuedVerifyEmail::class, 20);

    $this->travel(1)->days();
    $this->post(route('verification.send'))->assertRedirect();
    Notification::assertSentToTimes($user, QueuedVerifyEmail::class, 21);
});
