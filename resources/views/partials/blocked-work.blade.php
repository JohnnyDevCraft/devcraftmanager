{{-- Expects: $blockedWorkItems, $blockedFeatures, $failedCleanups, bool $showInstallation --}}

<div class="space-y-8">
    <section>
        <flux:heading size="lg" class="mb-3">{{ __('Blocked Features') }}</flux:heading>
        <div class="space-y-3">
            @forelse ($blockedFeatures as $feature)
                <div class="rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-700 dark:bg-zinc-900" wire:key="bf-{{ $feature->id }}">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="flex min-w-0 items-center gap-2">
                            <flux:badge size="sm" color="red">{{ __('Blocked') }}</flux:badge>
                            <a href="{{ route('features.show', $feature) }}" wire:navigate class="truncate font-medium">{{ $feature->name }}</a>
                            <flux:text class="text-xs">{{ $feature->workItem?->display_number }} · {{ $feature->project?->name }}</flux:text>
                            @if ($showInstallation ?? false)
                                <flux:badge size="sm" color="zinc">{{ $feature->installation->name }}</flux:badge>
                            @endif
                        </div>
                        <flux:button size="sm" variant="outline" wire:click="openResolve('feature', '{{ $feature->id }}')">
                            {{ __('Resolve…') }}
                        </flux:button>
                    </div>
                    @if ($log = $feature->logs->first())
                        <div class="mt-2 max-h-24 overflow-y-auto rounded-lg bg-red-50 p-2 text-xs break-words text-red-700 dark:bg-red-950 dark:text-red-300">
                            {{ Str::limit($log->content, 600) }}
                        </div>
                    @endif
                    <flux:text class="mt-2 text-xs">{{ __('Blocked :time', ['time' => $feature->timeInCurrentStage()]) }}</flux:text>
                </div>
            @empty
                <flux:text class="text-sm">{{ __('No blocked features.') }}</flux:text>
            @endforelse
        </div>
    </section>

    <section>
        <flux:heading size="lg" class="mb-3">{{ __('Blocked Work Items & Errors') }}</flux:heading>
        <div class="space-y-3">
            @forelse ($blockedWorkItems as $workItem)
                <div class="rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-700 dark:bg-zinc-900" wire:key="bwi-{{ $workItem->id }}">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="flex min-w-0 items-center gap-2">
                            <flux:badge size="sm" :color="\App\Support\StatusColor::workItem($workItem->status)">{{ $workItem->status->value }}</flux:badge>
                            <a href="{{ route('work-items.show', $workItem) }}" wire:navigate class="font-medium">{{ $workItem->display_number }}</a>
                            <span class="truncate text-sm">{{ $workItem->name }}</span>
                            @if ($showInstallation ?? false)
                                <flux:badge size="sm" color="zinc">{{ $workItem->installation->name }}</flux:badge>
                            @endif
                        </div>
                        <div class="flex gap-2">
                            @if ($workItem->hasActiveError())
                                <flux:button size="sm" variant="ghost" wire:click="dismissWorkItemError('{{ $workItem->id }}')">
                                    {{ __('Dismiss error') }}
                                </flux:button>
                            @endif
                            <flux:button size="sm" variant="outline" wire:click="openResolve('work_item', '{{ $workItem->id }}')">
                                {{ __('Resolve…') }}
                            </flux:button>
                        </div>
                    </div>
                    @if ($workItem->hasActiveError())
                        <div class="mt-2 max-h-24 overflow-y-auto rounded-lg bg-red-50 p-2 text-xs break-words text-red-700 dark:bg-red-950 dark:text-red-300">
                            {{ Str::limit($workItem->last_error, 600) }}
                        </div>
                        <flux:text class="mt-1 text-xs">{{ __('Raised :time', ['time' => $workItem->last_error_at?->diffForHumans() ?? __('earlier')]) }}</flux:text>
                    @endif
                </div>
            @empty
                <flux:text class="text-sm">{{ __('No blocked work items.') }}</flux:text>
            @endforelse
        </div>
    </section>

    <section>
        <flux:heading size="lg" class="mb-3">{{ __('Repository Cleanup Failures') }}</flux:heading>
        <div class="space-y-3">
            @forelse ($failedCleanups as $repo)
                <div class="rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-700 dark:bg-zinc-900" wire:key="rc-{{ $repo->id }}">
                    <div class="flex flex-wrap items-center gap-2">
                        <flux:badge size="sm" color="red">{{ __('Cleanup failed') }}</flux:badge>
                        <code class="text-xs">{{ $repo->folder_name }}</code>
                        <flux:text class="text-xs">{{ $repo->project?->name }} · {{ $repo->repoGroup?->name ?? __('No group') }}</flux:text>
                        @if ($showInstallation ?? false)
                            <flux:badge size="sm" color="zinc">{{ $repo->installation->name }}</flux:badge>
                        @endif
                        @if ($repo->features->isNotEmpty())
                            <flux:badge size="sm" color="amber">{{ __(':count active features affected', ['count' => $repo->features->count()]) }}</flux:badge>
                        @endif
                    </div>
                    @if ($repo->cleanup_error)
                        <div class="mt-2 max-h-24 overflow-y-auto rounded-lg bg-red-50 p-2 text-xs break-words text-red-700 dark:bg-red-950 dark:text-red-300">
                            {{ Str::limit($repo->cleanup_error, 600) }}
                        </div>
                    @endif
                </div>
            @empty
                <flux:text class="text-sm">{{ __('No repository cleanup failures.') }}</flux:text>
            @endforelse
        </div>
    </section>

    <flux:modal name="resolve-blocker" class="w-full max-w-md">
        <div class="space-y-4">
            <flux:heading size="lg">{{ __('Resolve blocker') }}</flux:heading>
            <flux:text class="text-sm">
                {{ __('Your instructions are queued as a directive. The DevCraft service applies them locally and reports the resulting workflow state on its next synchronization.') }}
            </flux:text>
            <flux:textarea wire:model="resolveInstructions" :label="__('Instructions')" rows="5" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button variant="primary" wire:click="submitResolution">{{ __('Queue directive') }}</flux:button>
            </div>
        </div>
    </flux:modal>
</div>
