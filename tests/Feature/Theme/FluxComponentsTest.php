<?php

use Illuminate\Support\Facades\Blade;

test('button exposes its variant', function (string $variant) {
    expect(Blade::render('<flux:button variant="'.$variant.'">Go</flux:button>'))
        ->toContain('data-variant="'.$variant.'"');
})->with(['primary', 'outline', 'ghost', 'subtle', 'filled', 'danger']);

test('button without a variant exposes the default variant', function () {
    expect(Blade::render('<flux:button>Go</flux:button>'))->toContain('data-variant="outline"');
});

test('badge exposes its colour', function (string $color) {
    expect(Blade::render('<flux:badge color="'.$color.'">Status</flux:badge>'))
        ->toContain('data-color="'.$color.'"');
})->with(['zinc', 'purple', 'indigo', 'blue', 'cyan', 'amber', 'lime', 'green', 'red', 'orange']);

test('callout exposes its resolved colour', function (string $markup, string $color) {
    expect(Blade::render($markup))->toContain('data-color="'.$color.'"');
})->with([
    'red colour' => ['<flux:callout color="red" heading="Oops" />', 'red'],
    'danger variant' => ['<flux:callout variant="danger" heading="Oops" />', 'red'],
    'no colour' => ['<flux:callout heading="Note" />', 'white'],
]);

test('button and badge keep their content and behaviour', function () {
    $button = Blade::render('<flux:button type="submit" wire:click="save">Save changes</flux:button>');
    $badge = Blade::render('<flux:badge color="green">Online</flux:badge>');

    expect($button)
        ->toContain('type="submit"')
        ->toContain('wire:click="save"')
        ->toContain('Save changes')
        ->and($badge)->toContain('Online');
});
