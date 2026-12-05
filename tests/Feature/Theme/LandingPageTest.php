<?php

use App\Models\User;

test('landing page shows the lockup and loads the shared theme', function () {
    $response = $this->get(route('home'));

    expect($response->getContent())->toMatch('#(resources/css/app|build/assets/app-[^"]+)\.css#');

    $response->assertOk()
        ->assertSee('class="dark"', false)
        ->assertSee('<meta name="color-scheme" content="dark">', false)
        ->assertSee('aria-label="DevCraft Manager"', false)
        ->assertSeeInOrder(['DEVCRAFT', 'MANAGER']);
});

test('landing page has no Laravel marketing content', function (string $text) {
    $this->get(route('home'))
        ->assertOk()
        ->assertDontSee($text, false);
})->with([
    'laravel.com/docs',
    'laracasts.com',
    'cloud.laravel.com',
    'incredibly rich ecosystem',
    "Let's get started",
]);

test('guest sees log in and register on the landing page', function () {
    $this->get(route('home'))
        ->assertOk()
        ->assertSee('href="'.route('login').'"', false)
        ->assertSee('href="'.route('register').'"', false)
        ->assertDontSee('href="'.route('dashboard').'"', false);
});

test('authenticated user sees dashboard on the landing page', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('home'))
        ->assertOk()
        ->assertSee('href="'.route('dashboard').'"', false)
        ->assertDontSee('href="'.route('login').'"', false);
});
