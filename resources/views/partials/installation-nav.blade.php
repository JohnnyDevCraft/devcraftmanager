@php
    $installationStatus = $installation->status();
    $lastSyncAt = $installation->lastSyncAt();
@endphp

<div class="mb-6 flex flex-col gap-4">
    <div class="flex flex-wrap items-center gap-3">
        <flux:heading size="xl" level="1" class="dc-page-head">{{ $installation->name }}</flux:heading>
        <flux:badge size="sm" :color="\App\Support\StatusColor::installation($installationStatus)">
            {{ $installationStatus->value }}
        </flux:badge>
        @if ($lastSyncAt)
            <flux:text class="text-xs">
                {{ __('Last sync :time', ['time' => $lastSyncAt->diffForHumans()]) }}
                @if ($lastSyncAt->lt(now()->subMinutes((int) config('devcraft.stale_after_minutes'))))
                    <flux:badge size="sm" color="amber" inset="top bottom">{{ __('Stale data') }}</flux:badge>
                @endif
            </flux:text>
            @if ($installation->lastSyncWasPartial())
                <flux:badge size="sm" color="amber">
                    {{ __('Partial sync') }} &middot; {{ trans_choice('{0} no open rejections|{1} :count open rejection|[2,*] :count open rejections', $installation->openRejectionCount(), ['count' => $installation->openRejectionCount()]) }}
                </flux:badge>
            @endif
        @else
            <flux:text class="text-xs">{{ __('Never synchronized') }}</flux:text>
        @endif
    </div>

    <flux:navbar scrollable class="-mx-2 border-b border-dc-line">
        <flux:navbar.item :href="route('installations.show', $installation)" :current="request()->routeIs('installations.show')" wire:navigate>{{ __('Overview') }}</flux:navbar.item>
        <flux:navbar.item :href="route('installations.board', $installation)" :current="request()->routeIs('installations.board')" wire:navigate>{{ __('Feature Board') }}</flux:navbar.item>
        <flux:navbar.item :href="route('installations.work-items', $installation)" :current="request()->routeIs('installations.work-items')" wire:navigate>{{ __('Work Items') }}</flux:navbar.item>
        <flux:navbar.item :href="route('installations.projects', $installation)" :current="request()->routeIs('installations.projects')" wire:navigate>{{ __('Projects') }}</flux:navbar.item>
        <flux:navbar.item :href="route('installations.repo-groups', $installation)" :current="request()->routeIs('installations.repo-groups')" wire:navigate>{{ __('Repo Groups') }}</flux:navbar.item>
        <flux:navbar.item :href="route('installations.repos', $installation)" :current="request()->routeIs('installations.repos')" wire:navigate>{{ __('Repositories') }}</flux:navbar.item>
        <flux:navbar.item :href="route('installations.blocked', $installation)" :current="request()->routeIs('installations.blocked')" wire:navigate>{{ __('Blocked Work') }}</flux:navbar.item>
        <flux:navbar.item :href="route('installations.directives', $installation)" :current="request()->routeIs('installations.directives')" wire:navigate>{{ __('Directives') }}</flux:navbar.item>
        <flux:navbar.item :href="route('installations.sync-history', $installation)" :current="request()->routeIs('installations.sync-history')" wire:navigate>{{ __('Sync History') }}</flux:navbar.item>
        <flux:navbar.item :href="route('installations.sync-health', $installation)" :current="request()->routeIs('installations.sync-health')" wire:navigate>{{ __('Sync Health') }}</flux:navbar.item>
    </flux:navbar>
</div>
