@props(['content' => null])

<div {{ $attributes->merge(['class' => 'markdown-body text-sm text-zinc-700 dark:text-zinc-300']) }}>
    {!! \App\Support\Markdown::render($content) !!}
</div>
