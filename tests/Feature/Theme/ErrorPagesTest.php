<?php

use Illuminate\Support\Facades\Route;

test('error pages are dark and branded and keep their status', function (int $status, string $message) {
    Route::get('/__theme-error/'.$status, fn () => abort($status));

    $this->get('/__theme-error/'.$status)
        ->assertStatus($status)
        ->assertSee('class="dark"', false)
        ->assertSee('<meta name="color-scheme" content="dark">', false)
        ->assertSee('aria-label="DevCraft Manager"', false)
        ->assertSee($message);
})->with([
    [401, 'Unauthorized'],
    [402, 'Payment Required'],
    [403, 'Forbidden'],
    [404, 'Not Found'],
    [419, 'Page Expired'],
    [429, 'Too Many Requests'],
    [503, 'Service Unavailable'],
]);

test('server error page is dark and branded when debug is off', function () {
    config(['app.debug' => false]);

    Route::get('/__theme-error/500', fn () => throw new RuntimeException('Boom'));

    $this->get('/__theme-error/500')
        ->assertStatus(500)
        ->assertSee('class="dark"', false)
        ->assertSee('aria-label="DevCraft Manager"', false)
        ->assertSee('Server Error')
        ->assertDontSee('Boom');
});

test('unknown url returns the themed 404', function () {
    $this->get('/definitely-missing')
        ->assertNotFound()
        ->assertSee('aria-label="DevCraft Manager"', false)
        ->assertSee('Not Found');
});
