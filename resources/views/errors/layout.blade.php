{{--
    DevCraft-themed error page. Plain Blade only: no Livewire, no authenticated user and no
    session data, so it also renders for 500 and 503 responses.
--}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head', ['title' => trim($__env->yieldContent('title'))])
    </head>
    <body class="min-h-screen antialiased">
        <div class="flex min-h-svh flex-col items-center justify-center gap-8 p-6 md:p-10">
            <x-app-logo href="{{ url('/') }}" />

            <x-panel class="w-full max-w-sm text-center">
                <p class="dc-label">@yield('code')</p>
                <h1 class="dc-page-head mt-2">@yield('message')</h1>
            </x-panel>
        </div>
    </body>
</html>
