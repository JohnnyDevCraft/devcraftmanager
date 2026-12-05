<?php

use App\Models\User;
use App\Notifications\QueuedVerifyEmail;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

test('profile page is displayed', function () {
    $this->actingAs($user = User::factory()->create());

    $this->get(route('profile.edit'))->assertOk();
});

test('profile information can be updated', function () {
    $user = User::factory()->create();

    $this->actingAs($user);

    $response = Livewire::test('pages::settings.profile')
        ->set('name', 'Test User')
        ->set('email', 'test@example.com')
        ->call('updateProfileInformation');

    $response->assertHasNoErrors();

    $user->refresh();

    expect($user->name)->toEqual('Test User');
    expect($user->email)->toEqual('test@example.com');
    expect($user->email_verified_at)->toBeNull();
});

test('email is stored in lowercase so the user can still log in', function () {
    $user = User::factory()->create();

    $this->actingAs($user);

    Livewire::test('pages::settings.profile')
        ->set('name', 'Test User')
        ->set('email', 'Test@Example.com')
        ->call('updateProfileInformation')
        ->assertHasNoErrors();

    expect($user->refresh()->email)->toEqual('test@example.com');

    $this->post(route('logout'));

    $this->post(route('login.store'), [
        'email' => 'Test@Example.com',
        'password' => 'password',
    ]);

    $this->assertAuthenticatedAs($user);
});

test('email must be unique regardless of case', function () {
    User::factory()->create(['email' => 'taken@example.com']);

    $this->actingAs(User::factory()->create());

    Livewire::test('pages::settings.profile')
        ->set('name', 'Test User')
        ->set('email', 'Taken@Example.com')
        ->call('updateProfileInformation')
        ->assertHasErrors(['email']);
});

test('email verification status is unchanged when email address is unchanged', function () {
    $user = User::factory()->create();

    $this->actingAs($user);

    $response = Livewire::test('pages::settings.profile')
        ->set('name', 'Test User')
        ->set('email', $user->email)
        ->call('updateProfileInformation');

    $response->assertHasNoErrors();

    expect($user->refresh()->email_verified_at)->not->toBeNull();
});

test('user can delete their account', function () {
    $user = User::factory()->create();

    $this->actingAs($user);

    $response = Livewire::test('pages::settings.delete-user-modal')
        ->set('password', 'password')
        ->call('deleteUser');

    $response
        ->assertHasNoErrors()
        ->assertRedirect('/');

    expect($user->fresh())->toBeNull();
    expect(auth()->check())->toBeFalse();
});

test('correct password must be provided to delete account', function () {
    $user = User::factory()->create();

    $this->actingAs($user);

    $response = Livewire::test('pages::settings.delete-user-modal')
        ->set('password', 'wrong-password')
        ->call('deleteUser');

    $response->assertHasErrors(['password']);

    expect($user->fresh())->not->toBeNull();
});

test('an unverified user can request a new verification email from the profile page', function () {
    $user = User::factory()->unverified()->create();
    Notification::fake();
    $this->actingAs($user);

    Livewire::test('pages::settings.profile')
        ->call('resendVerificationNotification')
        ->assertHasNoErrors();

    Notification::assertSentToTimes($user, QueuedVerifyEmail::class, 1);
});

test('a verified user resending from the profile page is sent nothing', function () {
    $user = User::factory()->create();
    Notification::fake();
    $this->actingAs($user);

    Livewire::test('pages::settings.profile')
        ->call('resendVerificationNotification')
        ->assertRedirect(route('dashboard', absolute: false));

    Notification::assertNothingSent();
});

test('profile resends are limited to six per minute for each user', function () {
    $user = User::factory()->unverified()->create();
    $otherUser = User::factory()->unverified()->create();
    Notification::fake();
    $this->actingAs($user);
    $profile = Livewire::test('pages::settings.profile');
    foreach (range(1, 6) as $attempt) {
        $profile->call('resendVerificationNotification')->assertHasNoErrors();
    }

    $profile->call('resendVerificationNotification');

    $profile->assertHasErrors('verification');
    Notification::assertSentToTimes($user, QueuedVerifyEmail::class, 6);

    $this->actingAs($otherUser);
    Livewire::test('pages::settings.profile')
        ->call('resendVerificationNotification')
        ->assertHasNoErrors();
    Notification::assertSentToTimes($otherUser, QueuedVerifyEmail::class, 1);

    $this->travel(61)->seconds();
    $this->actingAs($user);
    Livewire::test('pages::settings.profile')
        ->call('resendVerificationNotification')
        ->assertHasNoErrors();
    Notification::assertSentToTimes($user, QueuedVerifyEmail::class, 7);
});

test('the profile page says a requested verification email is on its way', function () {
    $user = User::factory()->unverified()->create();
    Notification::fake();
    $this->actingAs($user);

    Livewire::test('pages::settings.profile')
        ->call('resendVerificationNotification')
        ->assertSee('A new verification email is on its way to your email address.')
        ->assertDontSee('has been sent');
});
