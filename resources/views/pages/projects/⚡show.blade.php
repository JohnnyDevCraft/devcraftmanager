<?php

use App\Enums\FeatureStatus;
use App\Enums\WorkItemStatus;
use App\Models\Project;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Title('Project')] class extends Component {
    use AuthorizesRequests;

    public Project $project;

    #[Url]
    public string $tab = 'overview';

    #[Url]
    public string $docField = 'architecture';

    public bool $viewSource = false;

    public function mount(Project $project): void
    {
        $this->authorize('view', $project->installation);

        $this->project = $project->load('installation');
    }

    #[Computed]
    public function activeWorkItems()
    {
        return $this->project->workItemProjects()
            ->with('workItem')
            ->get()
            ->pluck('workItem')
            ->filter(fn ($workItem) => $workItem !== null && in_array($workItem->status, WorkItemStatus::activeStatuses(), true))
            ->values();
    }

    #[Computed]
    public function workItemLinks()
    {
        return $this->project->workItemProjects()->with('workItem')->get()->sortByDesc(fn ($link) => $link->workItem?->date_created)->values();
    }

    #[Computed]
    public function features()
    {
        return $this->project->features()->with(['workItem', 'repo.repoGroup'])->orderByDesc('start_date')->get();
    }

    #[Computed]
    public function repos()
    {
        return $this->project->repos()
            ->with('repoGroup')
            ->withCount(['features as active_features_count' => fn ($query) => $query->whereIn('status', FeatureStatus::activeStatuses())])
            ->orderBy('folder_name')
            ->get();
    }

    #[Computed]
    public function documentationContent(): ?string
    {
        return in_array($this->docField, Project::DOCUMENTATION_FIELDS, true)
            ? $this->project->{$this->docField}
            : null;
    }
}; ?>

<div class="w-full">
    <div class="mb-4 flex flex-wrap items-center gap-3">
        <flux:heading size="xl" level="1" class="dc-page-head">{{ $project->name }}</flux:heading>
        <flux:text class="text-xs">
            <a href="{{ route('installations.show', $project->installation) }}" wire:navigate class="dc-link">{{ $project->installation->name }}</a>
            · {{ __('Synced :time', ['time' => $project->synced_at?->diffForHumans() ?? __('never')]) }}
        </flux:text>
    </div>

    <flux:navbar class="mb-6 border-b border-dc-line">
        @foreach (['overview' => __('Overview'), 'documentation' => __('Documentation'), 'work-items' => __('Work Items'), 'features' => __('Features'), 'repos' => __('Repositories')] as $key => $label)
            <flux:navbar.item href="#" wire:click.prevent="$set('tab', '{{ $key }}')" :current="$tab === $key">{{ $label }}</flux:navbar.item>
        @endforeach
    </flux:navbar>

    @if ($tab === 'overview')
        <div class="grid gap-6 lg:grid-cols-2">
            <x-panel>
                <flux:heading size="lg" class="mb-2">{{ __('About') }}</flux:heading>
                <x-markdown :content="$project->description" />
                <flux:separator class="my-4" />
                <dl class="grid grid-cols-[auto_1fr] gap-x-6 gap-y-2 text-sm">
                    <dt class="text-zinc-500 dark:text-zinc-400">{{ __('Remote repository') }}</dt>
                    <dd>
                        @if ($project->isLocalOnly())
                            <flux:badge size="sm" color="zinc">{{ __('Local-only') }}</flux:badge>
                        @else
                            <a href="{{ $project->remote_repo_url }}" target="_blank" rel="noopener noreferrer" class="break-all dc-link underline">{{ $project->remote_repo_url }}</a>
                        @endif
                    </dd>
                    <dt class="text-zinc-500 dark:text-zinc-400">{{ __('Active work items') }}</dt>
                    <dd>{{ $this->activeWorkItems->count() }}</dd>
                    <dt class="text-zinc-500 dark:text-zinc-400">{{ __('Active features') }}</dt>
                    <dd>{{ $this->features->filter(fn ($feature) => in_array($feature->status, \App\Enums\FeatureStatus::activeStatuses(), true))->count() }}</dd>
                    <dt class="text-zinc-500 dark:text-zinc-400">{{ __('Repositories') }}</dt>
                    <dd>{{ $this->repos->count() }}</dd>
                    <dt class="text-zinc-500 dark:text-zinc-400">{{ __('Repository groups') }}</dt>
                    <dd>{{ $this->repos->pluck('repoGroup.name')->filter()->unique()->implode(', ') ?: '—' }}</dd>
                </dl>
            </x-panel>
        </div>
    @elseif ($tab === 'documentation')
        <div class="grid gap-6 lg:grid-cols-[14rem_1fr]">
            <div class="space-y-1">
                @foreach (\App\Models\Project::DOCUMENTATION_FIELDS as $field)
                    <button
                        type="button"
                        wire:click="$set('docField', '{{ $field }}')"
                        class="flex w-full items-center justify-between p-2 text-start text-sm transition {{ $docField === $field ? 'dc-list-item dc-list-item-active' : 'dc-list-item' }}"
                        wire:key="docfield-{{ $field }}"
                    >
                        <span class="font-medium capitalize">{{ $field }}</span>
                        @if (blank($project->{$field}))
                            <flux:badge size="sm" color="zinc">{{ __('Empty') }}</flux:badge>
                        @endif
                    </button>
                @endforeach
            </div>

            <x-panel class="min-w-0" x-data>
                <div class="mb-3 flex flex-wrap items-center justify-between gap-2 border-b border-dc-line pb-3">
                    <flux:heading size="lg" class="capitalize">{{ $docField }}</flux:heading>
                    <div class="flex items-center gap-2">
                        <flux:button size="xs" variant="outline" wire:click="$toggle('viewSource')">
                            {{ $viewSource ? __('Rendered') : __('Source') }}
                        </flux:button>
                        <flux:button size="xs" variant="outline" icon="clipboard"
                            x-on:click="navigator.clipboard.writeText($refs.projdoc.textContent); $flux.toast('{{ __('Copied to clipboard') }}')">
                            {{ __('Copy') }}
                        </flux:button>
                    </div>
                </div>

                <pre x-ref="projdoc" class="hidden">{{ $this->documentationContent }}</pre>

                @if (blank($this->documentationContent))
                    <flux:text class="text-sm">{{ __('This documentation field has no content. Project documentation is read-only in Manager.') }}</flux:text>
                @elseif ($viewSource)
                    <pre class="max-h-[32rem] overflow-auto rounded-lg bg-zinc-100 p-3 text-xs whitespace-pre-wrap dark:bg-zinc-800">{{ $this->documentationContent }}</pre>
                @else
                    <div class="max-h-[32rem] overflow-y-auto">
                        <x-markdown :content="$this->documentationContent" />
                    </div>
                @endif
            </x-panel>
        </div>
    @elseif ($tab === 'work-items')
        <flux:table>
            <flux:table.columns>
                <flux:table.column>{{ __('Number') }}</flux:table.column>
                <flux:table.column>{{ __('Name') }}</flux:table.column>
                <flux:table.column>{{ __('Status') }}</flux:table.column>
                <flux:table.column>{{ __('Association') }}</flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @forelse ($this->workItemLinks as $link)
                    <flux:table.row wire:key="pwi-{{ $link->id }}">
                        <flux:table.cell>
                            <x-maybe-link route="work-items.show" :model="$link->workItem" :fallback="__('Deleted work item')" class="font-medium">
                                {{ $link->workItem?->display_number }}
                            </x-maybe-link>
                        </flux:table.cell>
                        <flux:table.cell class="max-w-sm truncate">{{ $link->workItem?->name }}</flux:table.cell>
                        <flux:table.cell>
                            @if ($link->workItem)
                                <flux:badge size="sm" :color="\App\Support\StatusColor::workItem($link->workItem->status)">{{ $link->workItem->status->value }}</flux:badge>
                            @endif
                        </flux:table.cell>
                        <flux:table.cell>
                            <flux:badge size="sm" :color="$link->writes ? 'blue' : 'zinc'">{{ $link->writes ? __('Writes') : __('Reference Only') }}</flux:badge>
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row><flux:table.cell colspan="4">{{ __('No work items linked to this project.') }}</flux:table.cell></flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    @elseif ($tab === 'features')
        <flux:table>
            <flux:table.columns>
                <flux:table.column>{{ __('Feature') }}</flux:table.column>
                <flux:table.column>{{ __('Work Item') }}</flux:table.column>
                <flux:table.column>{{ __('Status') }}</flux:table.column>
                <flux:table.column>{{ __('Branch') }}</flux:table.column>
                <flux:table.column>{{ __('Started') }}</flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @forelse ($this->features as $feature)
                    <flux:table.row wire:key="pf-{{ $feature->id }}">
                        <flux:table.cell>
                            <a href="{{ route('features.show', $feature) }}" wire:navigate class="font-medium dc-link">{{ Str::limit($feature->name, 50) }}</a>
                        </flux:table.cell>
                        <flux:table.cell>{{ $feature->workItem?->display_number }}</flux:table.cell>
                        <flux:table.cell>
                            <flux:badge size="sm" :color="\App\Support\StatusColor::feature($feature->status)">{{ $feature->status->value }}</flux:badge>
                        </flux:table.cell>
                        <flux:table.cell>
                            @if ($feature->branch)
                                <code class="text-xs" title="{{ $feature->branch }}">{{ Str::limit($feature->branch, 40) }}</code>
                            @endif
                        </flux:table.cell>
                        <flux:table.cell>{{ $feature->start_date?->format('M j, Y') }}</flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row><flux:table.cell colspan="5">{{ __('No features for this project.') }}</flux:table.cell></flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    @elseif ($tab === 'repos')
        <flux:table>
            <flux:table.columns>
                <flux:table.column>{{ __('Folder') }}</flux:table.column>
                <flux:table.column>{{ __('Group') }}</flux:table.column>
                <flux:table.column>{{ __('Active work') }}</flux:table.column>
                <flux:table.column>{{ __('Cleanup') }}</flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @forelse ($this->repos as $repo)
                    <flux:table.row wire:key="pr-{{ $repo->id }}">
                        <flux:table.cell><code class="text-xs">{{ $repo->folder_name }}</code></flux:table.cell>
                        <flux:table.cell>{{ $repo->repoGroup?->name ?? '—' }}</flux:table.cell>
                        <flux:table.cell>{{ $repo->active_features_count }}</flux:table.cell>
                        <flux:table.cell>
                            @if ($repo->cleanup_status->value !== 'None')
                                <flux:badge size="sm" :color="$repo->hasFailedCleanup() ? 'red' : 'amber'">{{ $repo->cleanup_status->value }}</flux:badge>
                            @endif
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row><flux:table.cell colspan="4">{{ __('No repositories for this project.') }}</flux:table.cell></flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    @endif
</div>
