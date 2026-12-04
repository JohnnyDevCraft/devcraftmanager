<?php

use App\Services\DashboardService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Dashboard')] class extends Component {
    #[Computed]
    public function installations()
    {
        return app(DashboardService::class)->installationsFor(Auth::user());
    }

    #[Computed]
    public function metrics(): array
    {
        return app(DashboardService::class)->globalMetrics(Auth::user());
    }

    #[Computed]
    public function activity()
    {
        return app(DashboardService::class)->recentActivity(Auth::user());
    }
}; ?>

<div class="flex h-full w-full flex-1 flex-col gap-6">
    <flux:heading size="xl">{{ __('Global Dashboard') }}</flux:heading>

    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        @foreach ([
            ['label' => __('Installations'), 'value' => $this->metrics['installations'], 'hint' => __(':count online', ['count' => $this->metrics['online']])],
            ['label' => __('Active Work Items'), 'value' => $this->metrics['active_work_items'], 'hint' => __(':count blocked', ['count' => $this->metrics['blocked_work_items']])],
            ['label' => __('Active Features'), 'value' => $this->metrics['active_features'], 'hint' => __(':count blocked', ['count' => $this->metrics['blocked_features']])],
            ['label' => __('Open Directives'), 'value' => $this->metrics['pending_directives'], 'hint' => __(':count failed', ['count' => $this->metrics['failed_directives']])],
        ] as $card)
            <div class="rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-700 dark:bg-zinc-900">
                <flux:text class="text-xs uppercase tracking-wide">{{ $card['label'] }}</flux:text>
                <flux:heading size="xl" class="mt-1">{{ $card['value'] }}</flux:heading>
                <flux:text class="mt-1 text-xs">{{ $card['hint'] }}</flux:text>
            </div>
        @endforeach
    </div>

    @if (($this->metrics['blocked_work_items'] + $this->metrics['blocked_features']) > 0)
        <flux:callout icon="shield-exclamation" color="red">
            <flux:callout.heading>{{ __('Work requires manual intervention') }}</flux:callout.heading>
            <flux:callout.text>
                {{ __(':workItems blocked Work Items and :features blocked Features need attention.', ['workItems' => $this->metrics['blocked_work_items'], 'features' => $this->metrics['blocked_features']]) }}
            </flux:callout.text>
            <x-slot name="actions">
                <flux:button :href="route('blocked')" size="sm" wire:navigate>{{ __('Review blocked work') }}</flux:button>
            </x-slot>
        </flux:callout>
    @endif

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="lg:col-span-2">
            <flux:heading size="lg" class="mb-3">{{ __('Connected Installations') }}</flux:heading>

            @if ($this->installations->isEmpty())
                <div class="rounded-xl border border-dashed border-zinc-300 p-8 text-center dark:border-zinc-600">
                    <flux:heading size="lg">{{ __('No installations yet') }}</flux:heading>
                    <flux:text class="mt-2">
                        {{ __('Connect a DevCraft SDLC installation by signing in from the DevCraft desktop application. It will register itself and start synchronizing within a minute.') }}
                    </flux:text>
                </div>
            @else
                <div class="grid gap-4 md:grid-cols-2">
                    @foreach ($this->installations as $installation)
                        @php $status = $installation->status(); @endphp
                        <a href="{{ route('installations.show', $installation) }}" wire:navigate
                           class="rounded-xl border border-zinc-200 bg-white p-4 transition hover:border-zinc-400 dark:border-zinc-700 dark:bg-zinc-900 dark:hover:border-zinc-500">
                            <div class="flex items-center justify-between gap-2">
                                <flux:heading>{{ $installation->name }}</flux:heading>
                                <flux:badge size="sm" :color="\App\Support\StatusColor::installation($status)">{{ $status->value }}</flux:badge>
                            </div>
                            <flux:text class="mt-1 text-xs">{{ $installation->hostname }}</flux:text>
                            <div class="mt-3 flex flex-wrap gap-x-4 gap-y-1 text-xs text-zinc-500 dark:text-zinc-400">
                                <span>{{ __('Active work: :count', ['count' => $installation->active_work_count ?? 0]) }}</span>
                                <span>
                                    {{ $installation->last_successful_sync_at
                                        ? __('Synced :time', ['time' => $installation->last_successful_sync_at->diffForHumans()])
                                        : __('Never synchronized') }}
                                </span>
                            </div>
                        </a>
                    @endforeach
                </div>
            @endif
        </div>

        <div>
            <flux:heading size="lg" class="mb-3">{{ __('Recent Activity') }}</flux:heading>
            <div class="space-y-2">
                @forelse ($this->activity as $entry)
                    <div class="rounded-lg border border-zinc-200 p-3 text-sm dark:border-zinc-700">
                        <div class="flex items-center gap-2">
                            <flux:icon :name="$entry['type'] === 'directive' ? 'bolt' : 'arrow-path'" variant="micro" class="text-zinc-400" />
                            <span class="truncate">{{ $entry['description'] }}</span>
                        </div>
                        <flux:text class="mt-1 text-xs">
                            {{ $entry['installation'] }} · {{ $entry['timestamp']?->diffForHumans() }}
                        </flux:text>
                    </div>
                @empty
                    <flux:text class="text-sm">{{ __('No activity yet.') }}</flux:text>
                @endforelse
            </div>
        </div>
    </div>
</div>
