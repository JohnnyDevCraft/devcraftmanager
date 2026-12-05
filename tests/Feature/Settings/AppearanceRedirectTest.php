<?php

use App\Models\User;

test('verified user visiting the appearance route is redirected to profile', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('appearance.edit'))
        ->assertRedirect(route('profile.edit'));
});

test('guest visiting the appearance route is redirected to login', function () {
    $this->get(route('appearance.edit'))
        ->assertRedirect(route('login'));
});

test('unverified user visiting the appearance route is redirected to the verification notice', function () {
    $user = User::factory()->unverified()->create();

    $this->actingAs($user)
        ->get(route('appearance.edit'))
        ->assertRedirect(route('verification.notice'));
});

test('appearance route keeps its url', function () {
    expect(route('appearance.edit', absolute: false))->toBe('/settings/appearance');
});
