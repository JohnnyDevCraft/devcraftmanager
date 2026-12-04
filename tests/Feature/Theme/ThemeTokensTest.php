<?php

test('stylesheet defines the DevCraft.UI tokens', function (string $token) {
    expect(file_get_contents(resource_path('css/app.css')))->toContain($token);
})->with([
    'green' => '#22D85F',
    'green mid' => '#1CBB51',
    'green deep' => '#0E9A43',
    'purple' => '#5625D7',
    'purple light' => '#6234DF',
    'purple deep' => '#3815A9',
    'canvas' => '#05050A',
    'surface' => '#120A26',
    'surface raised' => '#190449',
    'surface green' => '#0F3622',
    'text' => '#E2EEF1',
    'text muted' => '#A9B8C0',
    'warning' => '#FFC857',
    'danger' => '#FF7A7A',
    'green edge' => 'rgba(34, 216, 95, 0.55)',
    'purple edge' => 'rgba(98, 52, 223, 0.7)',
    'color scheme' => 'color-scheme: dark',
]);

test('stylesheet and build do not load Instrument Sans', function (string $path) {
    expect(file_get_contents(base_path($path)))->not->toContain('Instrument Sans');
})->with(['resources/css/app.css', 'vite.config.js']);
