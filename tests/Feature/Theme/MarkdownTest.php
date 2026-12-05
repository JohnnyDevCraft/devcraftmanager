<?php

use Illuminate\Support\Facades\Blade;

test('markdown strips raw html and unsafe links inside the markdown wrapper', function () {
    $html = Blade::render('<x-markdown :content="$content" />', [
        'content' => "# Title\n\n<script>alert(1)</script>\n\n[bad](javascript:alert(1)) [good](https://example.com)",
    ]);

    expect($html)
        ->toContain('markdown-body')
        ->toContain('<h1>Title</h1>')
        ->toContain('href="https://example.com"')
        ->not->toContain('<script>')
        ->not->toContain('javascript:');
});
