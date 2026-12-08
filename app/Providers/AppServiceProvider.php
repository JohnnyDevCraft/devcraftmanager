<?php

namespace App\Providers;

use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Laravel\Passport\Passport;
use Symfony\Component\HttpFoundation\Response;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configurePassport();
        $this->configureRateLimiting();
    }

    /**
     * Throttle the unauthenticated desktop client discovery endpoint per IP.
     */
    protected function configureRateLimiting(): void
    {
        RateLimiter::for('desktop-client', fn (Request $request): Limit => Limit::perMinute(
            (int) config('devcraft.desktop_client.requests_per_minute')
        )->by((string) $request->ip()));
    }

    /**
     * Configure OAuth scopes and token lifetimes for DevCraft installations
     * and MCP clients.
     */
    protected function configurePassport(): void
    {
        Passport::tokensCan([
            'sync' => 'Register, heartbeat and synchronize a DevCraft installation',
            'mcp:read' => 'Read synchronized DevCraft work, documents and status',
            'mcp:write' => 'Queue directives for DevCraft installations',
        ]);

        Passport::authorizationView(
            fn (array $parameters): Response => response()->view('auth.oauth.authorize', $parameters)
        );

        Passport::tokensExpireIn(now()->addHours(12));
        Passport::refreshTokensExpireIn(now()->addDays(30));
        Passport::personalAccessTokensExpireIn(now()->addMonths(6));
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
