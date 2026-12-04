<?php

use App\Enums\WorkItemStatus;
use App\Models\Installation;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Work Items')] class extends Component {
    use AuthorizesRequests, WithPagination;

    public Installation $installation;

    #[Url]
    public string $status = '';

    #[Url]
    public string $search = '';

    public function mount(Installation $installation): void
    {
        $this->authorize('view', $installation);
        $this->installation = $installation;
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    #[Computed]
    public function workItems()
    {
        return $this->installation->workItems()
            ->when($this->status !== '', fn ($query) => $query->where('status', $this->status))
            ->when($this->search !== '', fn ($query) => $query->where(function ($q): void {
                $q->where('name', 'like', "%{$this->search}%")
                    ->orWhere('external_id', 'like', "%{$this->search}%");
            }))
            ->orderByDesc('date_created')
            ->paginate(25);
    }
}; ?>

<div class="w-full">
    @include('partials.installation-nav', ['installation' => $installation])

    <div class="mb-4 flex flex-wrap items-end gap-3">
        <flux:input wire:model.live.debounce.300ms="search" :placeholder="__('Search name or external id…')" icon="magnifying-glass" class="max-w-xs" />
        <flux:select wire:model.live="status" class="max-w-44">
            <flux:select.option value="">{{ __('All statuses') }}</flux:select.option>
            @foreach (\App\Enums\WorkItemStatus::cases() as $case)
                <flux:select.option value="{{ $case->value }}">{{ $case->value }}</flux:select.option>
            @endforeach
        </flux:select>
    </div>

    <flux:table :paginate="$this->workItems">
        <flux:table.columns>
            <flux:table.column>{{ __('Number') }}</flux:table.column>
            <flux:table.column>{{ __('Name') }}</flux:table.column>
            <flux:table.column>{{ __('Status') }}</flux:table.column>
            <flux:table.column>{{ __('System') }}</flux:table.column>
            <flux:table.column>{{ __('Automation') }}</flux:table.column>
            <flux:table.column>{{ __('Created') }}</flux:table.column>
            <flux:table.column>{{ __('Error') }}</flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @foreach ($this->workItems as $workItem)
                <flux:table.row wire:key="wi-{{ $workItem->id }}">
                    <flux:table.cell>
                        <a href="{{ route('work-items.show', $workItem) }}" wire:navigate class="font-medium text-blue-600 dark:text-blue-400">
                            {{ $workItem->display_number }}
                        </a>
                    </flux:table.cell>
                    <flux:table.cell class="max-w-sm truncate" title="{{ $workItem->name }}">{{ $workItem->name }}</flux:table.cell>
                    <flux:table.cell>
                        <flux:badge size="sm" :color="\App\Support\StatusColor::workItem($workItem->status)">{{ $workItem->status->value }}</flux:badge>
                    </flux:table.cell>
                    <flux:table.cell>{{ $workItem->system->value }}</flux:table.cell>
                    <flux:table.cell>{{ $workItem->automation_level->value }}</flux:table.cell>
                    <flux:table.cell>{{ $workItem->date_created?->format('M j, Y') }}</flux:table.cell>
                    <flux:table.cell>
                        @if ($workItem->hasActiveError())
                            <flux:badge size="sm" color="red">{{ __('Error') }}</flux:badge>
                        @endif
                    </flux:table.cell>
                </flux:table.row>
            @endforeach
        </flux:table.rows>
    </flux:table>
</div>
