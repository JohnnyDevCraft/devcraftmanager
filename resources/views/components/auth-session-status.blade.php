@props([
    'status',
])

@if ($status)
    <div {{ $attributes->merge(['class' => 'font-medium text-sm text-dc-green']) }}>
        {{ $status }}
    </div>
@endif
