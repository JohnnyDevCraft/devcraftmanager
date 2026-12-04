@props([
    'raised' => false,
])

{{-- DevCraft.UI panel (source .panel + .pad): surface fill, 45° clipped corners, green-to-purple edge. --}}
<div {{ $attributes->class(['dc-panel', 'dc-panel-raised' => $raised]) }}>
    {{ $slot }}
</div>
