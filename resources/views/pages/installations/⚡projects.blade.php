<?php

use App\Enums\FeatureStatus;
use App\Enums\WorkItemStatus;
use App\Models\Installation;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Projects')] class extends Component {
    use AuthorizesRequests;

    public Installation $installation;

    public function mount(Installation $installation): void
    {
        $this->authorize('view', $installation);
        $this->installation = $installation;
    }

    #[Computed]
    public function projects()
    {
        return $this->installation->projects()
            ->withCount([
                'repos',
                'features as active_features_count' => fn ($query) => $query->whereIn('status', FeatureStatus::activeStatuses()),
                'workItemProjects as work_item_links_count',
            ])
            ->orderBy('name')
            ->get();
    }
}; ?>

<div class="w-full">
    @include('partials.installation-nav', ['installation' => $installation])

    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
        @forelse ($this->projects as $project)
            <a href="{{ route('projects.show', $project) }}" wire:navigate
               class="rounded-xl border border-zinc-200 bg-white p-4 transition hover:border-zinc-400 dark:border-zinc-700 dark:bg-zinc-900 dark:hover:border-zinc-500">
                <flux:heading class="truncate">{{ $project->name }}</flux:heading>
                <flux:text class="mt-1 line-clamp-2 text-xs">{{ $project->description ?? __('No description') }}</flux:text>
                <div class="mt-3 flex flex-wrap gap-x-4 gap-y-1 text-xs text-zinc-500 dark:text-zinc-400">
                    <span>{{ __(':count repos', ['count' => $project->repos_count]) }}</span>
                    <span>{{ __(':count active features', ['count' => $project->active_features_count]) }}</span>
                    <span>{{ __(':count work item links', ['count' => $project->work_item_links_count]) }}</span>
                </div>
            </a>
        @empty
            <flux:text>{{ __('No projects synchronized yet.') }}</flux:text>
        @endforelse
    </div>
</div>
