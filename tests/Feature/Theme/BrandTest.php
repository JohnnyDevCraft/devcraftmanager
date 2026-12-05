<?php

use App\Models\Installation;
use App\Models\User;
use Laravel\Fortify\Features;
use Laravel\Passport\Database\Factories\ClientFactory;

test('app shell shows the DevCraft Manager lockup', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSeeInOrder(['DEVCRAFT', 'MANAGER'])
        ->assertSee('aria-label="DevCraft Manager"', false);
});

test('guest auth pages show the DevCraft Manager lockup', function (string $routeName) {
    $this->get(route($routeName))
        ->assertOk()
        ->assertSeeInOrder(['DEVCRAFT', 'MANAGER'])
        ->assertSee('aria-label="DevCraft Manager"', false);
})->with(['login', 'register', 'password.request']);

test('confirm password page shows the DevCraft Manager lockup', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('password.confirm'))
        ->assertOk()
        ->assertSee('aria-label="DevCraft Manager"', false);
});

test('verify email page shows the DevCraft Manager lockup', function () {
    $this->actingAs(User::factory()->unverified()->create())
        ->get(route('verification.notice'))
        ->assertOk()
        ->assertSee('aria-label="DevCraft Manager"', false);
});

test('two factor challenge page shows the DevCraft Manager lockup', function () {
    $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());

    $user = User::factory()->withTwoFactor()->create();

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect(route('two-factor.login'));

    $this->get(route('two-factor.login'))
        ->assertOk()
        ->assertSee('aria-label="DevCraft Manager"', false);
});

test('oauth authorize page shows the DevCraft Manager lockup', function () {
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
        ->assertSee('aria-label="DevCraft Manager"', false);
});

test('page titles name DevCraft Manager without changing the app name', function (string $routeName, bool $authenticated) {
    config(['app.name' => 'Laravel']);

    if ($authenticated) {
        $this->actingAs(User::factory()->create());
    }

    $html = $this->get(route($routeName))->assertOk()->getContent();

    preg_match('/<title>(.*?)<\/title>/s', $html, $title);

    expect($title[1] ?? '')->toContain('DevCraft Manager')->not->toContain('Laravel')
        ->and(config('app.name'))->toBe('Laravel');
})->with([
    'dashboard' => ['dashboard', true],
    'login' => ['login', false],
]);

test('head links the DevCraft icons', function () {
    $this->get(route('login'))
        ->assertOk()
        ->assertSee('href="/favicon.svg"', false)
        ->assertSee('href="/favicon.ico"', false)
        ->assertSee('href="/apple-touch-icon.png"', false);
});

test('every sidebar navigation item is still present', function () {
    $user = User::factory()->create(['name' => 'Ada Lovelace']);
    $installation = Installation::factory()->online()->create(['owner_user_id' => $user->id, 'name' => 'Ada Workstation']);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSeeInOrder(['Platform', 'Dashboard', 'Blocked Work', 'Installations', 'Ada Workstation'])
        ->assertSee('href="'.route('dashboard').'"', false)
        ->assertSee('href="'.route('blocked').'"', false)
        ->assertSee('href="'.route('installations.show', $installation).'"', false)
        ->assertSee('data-test="sidebar-menu-button"', false)
        ->assertSee('Ada Lovelace')
        ->assertSee('data-test="logout-button"', false);
});

test('installation navigation keeps every tab', function () {
    $user = User::factory()->create();
    $installation = Installation::factory()->online()->create(['owner_user_id' => $user->id]);

    $response = $this->actingAs($user)
        ->get(route('installations.show', $installation))
        ->assertOk()
        ->assertSeeInOrder(['Overview', 'Feature Board', 'Work Items', 'Projects', 'Repo Groups', 'Repositories', 'Blocked Work', 'Directives', 'Sync History']);

    foreach (['show', 'board', 'work-items', 'projects', 'repo-groups', 'repos', 'blocked', 'directives', 'sync-history'] as $tab) {
        $response->assertSee('href="'.route('installations.'.$tab, $installation).'"', false);
    }
});
