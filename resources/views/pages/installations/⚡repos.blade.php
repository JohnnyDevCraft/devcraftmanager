<?php

use App\Enums\FeatureStatus;
use App\Models\Installation;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Repositories')] class extends Component {
    use AuthorizesRequests;

    public Installation $installation;

    public function mount(Installation $installation): void
    {
        $this->authorize('view', $installation);
        $this->installation = $installation;
    }

    #[Computed]
    public function repos()
    {
        return $this->installation->repos()
            ->with(['project', 'repoGroup'])
            ->withCount(['features as active_features_count' => fn ($query) => $query->whereIn('status', FeatureStatus::activeStatuses())])
            ->orderBy('folder_name')
            ->get();
    }
}; ?>

<div class="w-full">
    @include('partials.installation-nav', ['installation' => $installation])

    <flux:table>
        <flux:table.columns>
            <flux:table.column>{{ __('Folder') }}</flux:table.column>
            <flux:table.column>{{ __('Project') }}</flux:table.column>
            <flux:table.column>{{ __('Group') }}</flux:table.column>
            <flux:table.column>{{ __('Active work') }}</flux:table.column>
            <flux:table.column>{{ __('Cleanup') }}</flux:table.column>
            <flux:table.column>{{ __('Flags') }}</flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @forelse ($this->repos as $repo)
                <flux:table.row wire:key="repo-{{ $repo->id }}">
                    <flux:table.cell class="font-medium"><code class="text-xs">{{ $repo->folder_name }}</code></flux:table.cell>
                    <flux:table.cell>
                        <a href="{{ route('projects.show', $repo->project) }}" wire:navigate class="text-blue-600 dark:text-blue-400">{{ $repo->project?->name }}</a>
                    </flux:table.cell>
                    <flux:table.cell>{{ $repo->repoGroup?->name ?? '—' }}</flux:table.cell>
                    <flux:table.cell>{{ $repo->active_features_count }}</flux:table.cell>
                    <flux:table.cell>
                        @if ($repo->cleanup_status->value !== 'None')
                            <flux:badge size="sm" :color="$repo->hasFailedCleanup() ? 'red' : 'amber'" title="{{ Str::limit($repo->cleanup_error, 300) }}">
                                {{ $repo->cleanup_status->value }}
                            </flux:badge>
                        @endif
                    </flux:table.cell>
                    <flux:table.cell>
                        @if ($repo->missing)
                            <flux:badge size="sm" color="orange">{{ __('Missing') }}</flux:badge>
                        @endif
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="6">{{ __('No repositories synchronized yet.') }}</flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>
</div>
