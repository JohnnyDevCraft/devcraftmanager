@props([
    'sidebar' => false,
])

{{--
    DevCraft Manager lockup: the DevCraft mark with DEVCRAFT and MANAGER stacked beside it.
    The visual text is hidden from assistive technology; the anchor carries the accessible name.
    `sidebar` adds the split purple/green divider under the brand.
--}}
@if ($sidebar)
    <div class="dc-brand-block">
@endif
<a {{ $attributes->merge(['href' => route('home'), 'class' => 'dc-brand', 'aria-label' => config('devcraft.brand_name')]) }}>
    <x-app-logo-icon />
    <span class="dc-wordmark" aria-hidden="true">
        <span class="dc-wordmark-name">DEVCRAFT</span>
        <span class="dc-wordmark-product">MANAGER</span>
    </span>
</a>
@if ($sidebar)
        <div class="dc-divider" aria-hidden="true"></div>
    </div>
@endif
