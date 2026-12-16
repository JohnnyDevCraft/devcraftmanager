<?php

use App\Enums\SyncRejectionReason;
use App\Models\Installation;
use App\Services\Sync\SyncCompleteness;
use App\Services\Sync\SyncService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Sync Health')] class extends Component {
    use AuthorizesRequests, WithPagination;

    public Installation $installation;

    #[Url]
    public string $search = '';

    #[Url(as: 'type')]
    public string $entityType = '';

    #[Url]
    public string $reason = '';

    public function mount(Installation $installation): void
    {
        $this->authorize('view', $installation);
        $this->installation = $installation;
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'entityType', 'reason'], true)) {
            $this->resetPage();
        }
    }

    #[Computed]
    public function countsByType(): array
    {
        return app(SyncCompleteness::class)->countsByType($this->installation);
    }

    #[Computed]
    public function countsByProject(): array
    {
        return app(SyncCompleteness::class)->countsByProject($this->installation);
    }

    #[Computed]
    public function openRejectionCounts(): array
    {
        return app(SyncCompleteness::class)->openRejectionCounts($this->installation);
    }

    #[Computed]
    public function rejections()
    {
        return app(SyncCompleteness::class)->openRejections(
            $this->installation,
            $this->search,
            in_array($this->entityType, array_keys(SyncService::ENTITY_APPLIERS), true) ? $this->entityType : null,
            SyncRejectionReason::tryFrom($this->reason)?->value,
        );
    }

    /**
     * @return list<string>
     */
    public function entityTypes(): array
    {
        return array_keys(SyncService::ENTITY_APPLIERS);
    }

    /**
     * @return list<string>
     */
    public function projectColumns(): array
    {
        return ['repos', 'work_item_projects', 'features', 'feature_docs', 'feature_logs'];
    }
}; ?>

<div class="w-full">
    @include('partials.installation-nav', ['installation' => $installation])

    <div class="mb-6 grid gap-6 lg:grid-cols-2">
        <x-panel>
            <flux:heading size="lg" class="mb-3">{{ __('Records by type') }}</flux:heading>
            <flux:table>
                <flux:table.columns>
                    <flux:table.column>{{ __('Entity type') }}</flux:table.column>
                    <flux:table.column align="end">{{ __('Live') }}</flux:table.column>
                    <flux:table.column align="end">{{ __('Deleted') }}</flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @foreach ($this->countsByType as $row)
                        <flux:table.row wire:key="type-{{ $row['entity_type'] }}">
                            <flux:table.cell><code class="text-xs">{{ $row['entity_type'] }}</code></flux:table.cell>
                            <flux:table.cell align="end">{{ number_format($row['live']) }}</flux:table.cell>
                            <flux:table.cell align="end">{{ number_format($row['deleted']) }}</flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>
        </x-panel>

        <x-panel>
            <flux:heading size="lg" class="mb-3">{{ __('Open rejections') }}</flux:heading>
            <flux:text class="mb-3 text-sm">
                {{ __('Records Manager refused. Each stays listed until the installation sends it again successfully or deletes it.') }}
            </flux:text>
            <flux:table>
                <flux:table.columns>
                    <flux:table.column>{{ __('Entity type') }}</flux:table.column>
                    <flux:table.column>{{ __('Reason') }}</flux:table.column>
                    <flux:table.column align="end">{{ __('Open') }}</flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @forelse ($this->openRejectionCounts as $row)
                        <flux:table.row wire:key="rejection-count-{{ $row['entity_type'] }}-{{ $row['reason']->value }}">
                            <flux:table.cell><code class="text-xs">{{ $row['entity_type'] }}</code></flux:table.cell>
                            <flux:table.cell>{{ $row['reason']->label() }}</flux:table.cell>
                            <flux:table.cell align="end">{{ number_format($row['total']) }}</flux:table.cell>
                        </flux:table.row>
                    @empty
                        <flux:table.row>
                            <flux:table.cell colspan="3">{{ __('No open rejections.') }}</flux:table.cell>
                        </flux:table.row>
                    @endforelse
                </flux:table.rows>
            </flux:table>
        </x-panel>
    </div>

    <x-panel class="mb-6">
        <flux:heading size="lg" class="mb-3">{{ __('Records by project') }}</flux:heading>
        <flux:text class="mb-3 text-sm">{{ __('Live / deleted. Documents and logs are counted through their Feature.') }}</flux:text>
        <flux:table>
            <flux:table.columns>
                <flux:table.column>{{ __('Project') }}</flux:table.column>
                <flux:table.column align="end">{{ __('Repos') }}</flux:table.column>
                <flux:table.column align="end">{{ __('Work item links') }}</flux:table.column>
                <flux:table.column align="end">{{ __('Features') }}</flux:table.column>
                <flux:table.column align="end">{{ __('Documents') }}</flux:table.column>
                <flux:table.column align="end">{{ __('Logs') }}</flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @forelse ($this->countsByProject as $project)
                    <flux:table.row wire:key="project-{{ $project['id'] }}">
                        <flux:table.cell>
                            <span class="font-medium">{{ $project['name'] }}</span>
                            @if ($project['deleted'])
                                <flux:badge size="sm" color="red" inset="top bottom">{{ __('Deleted') }}</flux:badge>
                            @endif
                            @if ($project['local_only'])
                                <flux:badge size="sm" color="zinc" inset="top bottom">{{ __('Local-only') }}</flux:badge>
                            @endif
                        </flux:table.cell>
                        @foreach ($this->projectColumns() as $column)
                            <flux:table.cell align="end">{{ $project['counts'][$column]['live'] }} / {{ $project['counts'][$column]['deleted'] }}</flux:table.cell>
                        @endforeach
                    </flux:table.row>
                @empty
                    <flux:table.row>
                        <flux:table.cell colspan="6">{{ __('No projects synchronized yet.') }}</flux:table.cell>
                    </flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </x-panel>

    <flux:heading size="lg" class="mb-3">{{ __('Rejected records') }}</flux:heading>
    <div class="mb-4 grid gap-3 sm:grid-cols-[1fr_12rem_12rem]">
        <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" :placeholder="__('Search source id or message')" :label="__('Search')" />
        <flux:select wire:model.live="entityType" :label="__('Entity type')">
            <flux:select.option value="">{{ __('All types') }}</flux:select.option>
            @foreach ($this->entityTypes() as $type)
                <flux:select.option :value="$type">{{ $type }}</flux:select.option>
            @endforeach
        </flux:select>
        <flux:select wire:model.live="reason" :label="__('Reason')">
            <flux:select.option value="">{{ __('All reasons') }}</flux:select.option>
            @foreach (\App\Enums\SyncRejectionReason::cases() as $case)
                <flux:select.option :value="$case->value">{{ $case->label() }}</flux:select.option>
            @endforeach
        </flux:select>
    </div>

    <flux:table :paginate="$this->rejections">
        <flux:table.columns>
            <flux:table.column>{{ __('Entity type') }}</flux:table.column>
            <flux:table.column>{{ __('Source id') }}</flux:table.column>
            <flux:table.column>{{ __('Reason') }}</flux:table.column>
            <flux:table.column>{{ __('Parent') }}</flux:table.column>
            <flux:table.column>{{ __('Message') }}</flux:table.column>
            <flux:table.column>{{ __('First seen') }}</flux:table.column>
            <flux:table.column>{{ __('Last seen') }}</flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @forelse ($this->rejections as $rejection)
                <flux:table.row wire:key="rejection-{{ $rejection->id }}">
                    <flux:table.cell><code class="text-xs">{{ $rejection->entity_type }}</code></flux:table.cell>
                    <flux:table.cell><code class="text-xs">{{ $rejection->source_id }}</code></flux:table.cell>
                    <flux:table.cell>
                        <flux:badge size="sm" :color="$rejection->reason_code === \App\Enums\SyncRejectionReason::MissingParent ? 'amber' : 'red'">{{ $rejection->reason_code->label() }}</flux:badge>
                    </flux:table.cell>
                    <flux:table.cell>
                        @if ($rejection->parent_source_id)
                            <code class="text-xs">{{ $rejection->parent_entity_type }} {{ $rejection->parent_source_id }}</code>
                        @else
                            —
                        @endif
                    </flux:table.cell>
                    <flux:table.cell class="max-w-sm whitespace-normal break-words text-xs">{{ Str::limit($rejection->message, 300) }}</flux:table.cell>
                    <flux:table.cell>{{ $rejection->first_seen_at->diffForHumans(short: true) }}</flux:table.cell>
                    <flux:table.cell>{{ $rejection->last_seen_at->diffForHumans(short: true) }}</flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="7">{{ __('No open rejections match.') }}</flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>
</div>
