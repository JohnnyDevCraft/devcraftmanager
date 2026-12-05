<?php

use App\Models\User;
use Laravel\Fortify\Features;
use Laravel\Passport\Database\Factories\ClientFactory;
use Livewire\Livewire;

test('settings pages show no theme controls', function (string $routeName) {
    $user = User::factory()->create();

    $response = $this->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->get(route($routeName));

    $response->assertOk()
        ->assertDontSee('Appearance')
        ->assertDontSee('wire:model="appearance"', false)
        ->assertDontSee('flux:radio', false);
})->with(['profile.edit', 'security.edit']);

test('pages do not include the theme switching script', function (string $routeName, bool $authenticated) {
    if ($authenticated) {
        $this->actingAs(User::factory()->create());
    }

    $this->get(route($routeName))
        ->assertOk()
        ->assertDontSee('flux.appearance', false)
        ->assertDontSee('applyAppearance', false);
})->with([
    'dashboard' => ['dashboard', true],
    'profile' => ['profile.edit', true],
    'login' => ['login', false],
]);

test('app and auth documents declare dark', function (string $routeName, bool $authenticated) {
    if ($authenticated) {
        $this->actingAs(User::factory()->create());
    }

    $this->get(route($routeName))
        ->assertOk()
        ->assertSee('<html lang="'.str_replace('_', '-', app()->getLocale()).'" class="dark">', false)
        ->assertSee('<meta name="color-scheme" content="dark">', false);
})->with([
    'dashboard' => ['dashboard', true],
    'login' => ['login', false],
    'register' => ['register', false],
    'forgot password' => ['password.request', false],
]);

test('oauth authorize document declares dark', function () {
    $this->artisan('passport:keys', ['--force' => true]);

    $client = ClientFactory::new()->asPublic()->create([
        'redirect_uris' => ['http://127.0.0.1:53682/callback'],
        'grant_types' => ['authorization_code', 'refresh_token'],
    ]);

    $this->actingAs(User::factory()->create())
        ->get('/oauth/authorize?'.http_build_query([
            'client_id' => $client->id,
            'redirect_uri' => 'http://127.0.0.1:53682/callback',
            'response_type' => 'code',
            'scope' => 'sync',
            'state' => str_repeat('s', 32),
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', str_repeat('v', 64), true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
        ]))
        ->assertOk()
        ->assertSee('class="dark"', false)
        ->assertSee('<meta name="color-scheme" content="dark">', false);
});

test('two factor setup modal does not read the appearance setting', function () {
    $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());

    $this->actingAs(User::factory()->create());

    Livewire::test('pages::settings.two-factor-setup-modal', ['requiresConfirmation' => true])
        ->call('startTwoFactorSetup')
        ->assertSeeHtml('<svg')
        ->assertDontSeeHtml('$flux.appearance');
});

test('navigation progress bar uses brand green', function () {
    expect(config('livewire.navigate.progress_bar_color'))->toBe('#22D85F');

    $this->actingAs(User::factory()->create())
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('#22D85F', false);
});
