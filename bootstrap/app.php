<?php

use App\Exceptions\SyncConflictException;
use App\Exceptions\SyncRecordRejectedException;
use App\Http\Middleware\EnsureInstallationBound;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'installation.bound' => EnsureInstallationBound::class,
        ]);

        // Synchronized document contents must be preserved byte-for-byte, so
        // the global string munging middleware skips synchronization payloads.
        $middleware->trimStrings(except: [
            fn (Request $request): bool => $request->is('api/v1/sync/*'),
        ]);

        $middleware->convertEmptyStringsToNull(except: [
            fn (Request $request): bool => $request->is('api/v1/sync/*'),
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (SyncConflictException $exception, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json(['message' => $exception->getMessage()], 409);
            }

            return null;
        });

        $exceptions->render(function (SyncRecordRejectedException $exception, Request $request) {
            if ($exception->entityType === null || ! ($request->is('api/*') || $request->expectsJson())) {
                return null;
            }

            return response()->json($exception->toResponseBody(), $exception->status);
        });
    })->create();
