<?php

use App\Enums\DirectiveStatus;
use App\Enums\FeatureStatus;
use App\Enums\WorkItemStatus;
use App\Models\Installation;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Installation')] class extends Component {
    use AuthorizesRequests;

    public Installation $installation;

    public function mount(Installation $installation): void
    {
        $this->authorize('view', $installation);
        $this->installation = $installation;
    }

    public function toggleRemoteDirectives(): void
    {
        $this->authorize('administer', $this->installation);

        $this->installation->forceFill([
            'remote_directives_enabled' => ! $this->installation->remote_directives_enabled,
        ])->save();
    }

    #[Computed]
    public function stats(): array
    {
        return [
            'projects' => $this->installation->projects()->count(),
            'repo_groups' => $this->installation->repoGroups()->count(),
            'repos' => $this->installation->repos()->count(),
            'active_work_items' => $this->installation->workItems()->whereIn('status', WorkItemStatus::activeStatuses())->count(),
            'active_features' => $this->installation->features()->whereIn('status', FeatureStatus::activeStatuses())->count(),
            'blocked_features' => $this->installation->features()->where('status', FeatureStatus::Blocked)->count(),
            'open_directives' => $this->installation->directives()->whereIn('status', DirectiveStatus::openStatuses())->count(),
        ];
    }

    #[Computed]
    public function canAdminister(): bool
    {
        return Gate::allows('administer', $this->installation);
    }
}; ?>

<div class="w-full">
    @include('partials.installation-nav', ['installation' => $installation])

    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        @foreach ([
            [__('Projects'), $this->stats['projects'], route('installations.projects', $installation)],
            [__('Repositories'), $this->stats['repos'], route('installations.repos', $installation)],
            [__('Active Work Items'), $this->stats['active_work_items'], route('installations.work-items', $installation)],
            [__('Active Features'), $this->stats['active_features'], route('installations.board', $installation)],
            [__('Repo Groups'), $this->stats['repo_groups'], route('installations.repo-groups', $installation)],
            [__('Blocked Features'), $this->stats['blocked_features'], route('installations.blocked', $installation)],
            [__('Open Directives'), $this->stats['open_directives'], route('installations.directives', $installation)],
        ] as [$label, $value, $href])
            <a href="{{ $href }}" wire:navigate class="rounded-xl border border-zinc-200 bg-white p-4 transition hover:border-zinc-400 dark:border-zinc-700 dark:bg-zinc-900 dark:hover:border-zinc-500">
                <flux:text class="text-xs uppercase tracking-wide">{{ $label }}</flux:text>
                <flux:heading size="xl" class="mt-1">{{ $value }}</flux:heading>
            </a>
        @endforeach
    </div>

    <div class="mt-6 grid gap-6 lg:grid-cols-2">
        <div class="rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-700 dark:bg-zinc-900">
            <flux:heading size="lg">{{ __('Installation Details') }}</flux:heading>
            <dl class="mt-3 grid grid-cols-[auto_1fr] gap-x-6 gap-y-2 text-sm">
                <dt class="text-zinc-500 dark:text-zinc-400">{{ __('Hostname') }}</dt>
                <dd>{{ $installation->hostname }}</dd>
                <dt class="text-zinc-500 dark:text-zinc-400">{{ __('Operating system') }}</dt>
                <dd>{{ $installation->operating_system ?? '—' }}</dd>
                <dt class="text-zinc-500 dark:text-zinc-400">{{ __('DevCraft version') }}</dt>
                <dd>{{ $installation->devcraft_version ?? '—' }}</dd>
                <dt class="text-zinc-500 dark:text-zinc-400">{{ __('Service version') }}</dt>
                <dd>{{ $installation->service_version ?? '—' }}</dd>
                <dt class="text-zinc-500 dark:text-zinc-400">{{ __('Sync interval') }}</dt>
                <dd>{{ __(':seconds seconds', ['seconds' => $installation->sync_interval_seconds]) }}</dd>
                <dt class="text-zinc-500 dark:text-zinc-400">{{ __('Registered') }}</dt>
                <dd>{{ $installation->registered_at?->toDayDateTimeString() }}</dd>
                <dt class="text-zinc-500 dark:text-zinc-400">{{ __('Last heartbeat') }}</dt>
                <dd>{{ $installation->last_heartbeat_at?->diffForHumans() ?? __('Never') }}</dd>
                <dt class="text-zinc-500 dark:text-zinc-400">{{ __('Last failed sync') }}</dt>
                <dd>{{ $installation->last_failed_sync_at?->diffForHumans() ?? '—' }}</dd>
            </dl>

            @if ($installation->last_sync_error)
                <flux:callout icon="exclamation-triangle" color="red" class="mt-4">
                    <flux:callout.text class="break-words">{{ Str::limit($installation->last_sync_error, 500) }}</flux:callout.text>
                </flux:callout>
            @endif
        </div>

        <div class="rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-700 dark:bg-zinc-900">
            <flux:heading size="lg">{{ __('Remote Management') }}</flux:heading>
            <flux:text class="mt-2 text-sm">
                {{ __('When remote directives are enabled, users and MCP clients can queue workflow actions that the DevCraft service executes on its next synchronization cycle. DevCraft Manager never runs agents itself.') }}
            </flux:text>

            <div class="mt-4 flex items-center gap-3">
                <flux:badge :color="$installation->remote_directives_enabled ? 'green' : 'zinc'">
                    {{ $installation->remote_directives_enabled ? __('Directives enabled') : __('Directives disabled') }}
                </flux:badge>

                @if ($this->canAdminister)
                    <flux:button size="sm" variant="outline" wire:click="toggleRemoteDirectives">
                        {{ $installation->remote_directives_enabled ? __('Disable') : __('Enable') }}
                    </flux:button>
                @endif
            </div>

            @if ($installation->description)
                <flux:separator class="my-4" />
                <flux:text class="text-sm">{{ $installation->description }}</flux:text>
            @endif
        </div>
    </div>
</div>
