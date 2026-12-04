<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head', ['title' => __('Welcome')])
    </head>
    <body class="min-h-screen antialiased">
        <div class="flex min-h-svh flex-col items-center justify-center gap-8 p-6 md:p-10">
            <x-app-logo href="{{ route('home') }}" />

            @if (Route::has('login'))
                <nav class="flex flex-wrap items-center justify-center gap-3">
                    @auth
                        <flux:button variant="primary" href="{{ route('dashboard') }}">
                            {{ __('Dashboard') }}
                        </flux:button>
                    @else
                        <flux:button variant="primary" href="{{ route('login') }}">
                            {{ __('Log in') }}
                        </flux:button>

                        @if (Route::has('register'))
                            <flux:button href="{{ route('register') }}">
                                {{ __('Register') }}
                            </flux:button>
                        @endif
                    @endauth
                </nav>
            @endif
        </div>
    </body>
</html>
