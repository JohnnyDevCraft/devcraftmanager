<?php

use App\Http\Controllers\Api\V1\DesktopClientController;
use App\Http\Controllers\Api\V1\DirectiveController;
use App\Http\Controllers\Api\V1\InstallationController;
use App\Http\Controllers\Api\V1\SyncController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Laravel\Passport\Http\Middleware\CheckToken;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:api');

// Unauthenticated: a desktop installation reads this before it has a token.
Route::get('v1/oauth/desktop-client', [DesktopClientController::class, 'show'])
    ->middleware('throttle:desktop-client')
    ->name('api.v1.oauth.desktop-client');

Route::prefix('v1')->name('api.v1.')->middleware(['auth:api', CheckToken::using('sync')])->group(function (): void {
    Route::post('installations/register', [InstallationController::class, 'register'])->name('installations.register');

    Route::middleware('installation.bound')->group(function (): void {
        Route::get('installations/current', [InstallationController::class, 'current'])->name('installations.current');
        Route::post('installations/heartbeat', [InstallationController::class, 'heartbeat'])->name('installations.heartbeat');
        Route::post('installations/disconnect', [InstallationController::class, 'disconnect'])->name('installations.disconnect');

        Route::get('sync/cursors', [SyncController::class, 'cursors'])->name('sync.cursors');
        Route::get('sync/inventory', [SyncController::class, 'inventory'])->name('sync.inventory');
        Route::post('sync/sessions', [SyncController::class, 'startSession'])->name('sync.sessions.store');
        Route::put('sync/sessions/{sessionId}/batches/{batchNumber}', [SyncController::class, 'applyBatch'])
            ->whereNumber('batchNumber')
            ->name('sync.sessions.batches.apply');
        Route::post('sync/sessions/{sessionId}/complete', [SyncController::class, 'completeSession'])->name('sync.sessions.complete');

        Route::get('directives/pending', [DirectiveController::class, 'pending'])->name('directives.pending');
        Route::post('directives/{directiveId}/acknowledge', [DirectiveController::class, 'acknowledge'])->name('directives.acknowledge');
        Route::post('directives/{directiveId}/events', [DirectiveController::class, 'events'])->name('directives.events');
    });
});
