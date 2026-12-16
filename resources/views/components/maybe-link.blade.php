@props(['route', 'model' => null, 'fallback'])

{{-- Links to a synchronized parent, or shows plain text when the parent has been soft-deleted. --}}
@if ($model)
    <a href="{{ route($route, $model) }}" wire:navigate {{ $attributes->merge(['class' => 'dc-link']) }}>{{ $slot }}</a>
@else
    <span class="text-zinc-500 dark:text-zinc-400">{{ $fallback }}</span>
@endif
