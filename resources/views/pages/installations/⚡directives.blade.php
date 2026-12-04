<?php

use App\Models\Installation;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Directives')] class extends Component {
    use AuthorizesRequests, WithPagination;

    public Installation $installation;

    #[Url]
    public string $status = '';

    public function mount(Installation $installation): void
    {
        $this->authorize('view', $installation);
        $this->installation = $installation;
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    #[Computed]
    public function directives()
    {
        return $this->installation->directives()
            ->with(['issuedBy', 'workItem', 'feature'])
            ->when($this->status !== '', fn ($query) => $query->where('status', $this->status))
            ->latest('created_at')
            ->paginate(25);
    }
}; ?>

<div class="w-full">
    @include('partials.installation-nav', ['installation' => $installation])

    <div class="mb-4">
        <flux:select wire:model.live="status" class="max-w-44">
            <flux:select.option value="">{{ __('All statuses') }}</flux:select.option>
            @foreach (\App\Enums\DirectiveStatus::cases() as $case)
                <flux:select.option value="{{ $case->value }}">{{ $case->value }}</flux:select.option>
            @endforeach
        </flux:select>
    </div>

    <flux:table :paginate="$this->directives">
        <flux:table.columns>
            <flux:table.column>{{ __('Type') }}</flux:table.column>
            <flux:table.column>{{ __('Target') }}</flux:table.column>
            <flux:table.column>{{ __('Status') }}</flux:table.column>
            <flux:table.column>{{ __('Source') }}</flux:table.column>
            <flux:table.column>{{ __('Issued by') }}</flux:table.column>
            <flux:table.column>{{ __('Created') }}</flux:table.column>
            <flux:table.column>{{ __('Completed') }}</flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @forelse ($this->directives as $directive)
                <flux:table.row wire:key="directive-{{ $directive->id }}">
                    <flux:table.cell class="font-medium">{{ $directive->type->value }}</flux:table.cell>
                    <flux:table.cell>
                        @if ($directive->feature)
                            <a href="{{ route('features.show', $directive->feature) }}" wire:navigate class="text-blue-600 dark:text-blue-400">{{ Str::limit($directive->feature->name, 40) }}</a>
                        @elseif ($directive->workItem)
                            <a href="{{ route('work-items.show', $directive->workItem) }}" wire:navigate class="text-blue-600 dark:text-blue-400">{{ $directive->workItem->display_number }}</a>
                        @else
                            —
                        @endif
                    </flux:table.cell>
                    <flux:table.cell>
                        <flux:badge size="sm" :color="\App\Support\StatusColor::directive($directive->status)" title="{{ Str::limit($directive->last_error, 300) }}">
                            {{ $directive->status->value }}
                        </flux:badge>
                    </flux:table.cell>
                    <flux:table.cell>{{ $directive->source->value }}</flux:table.cell>
                    <flux:table.cell>{{ $directive->issuedBy?->name }}</flux:table.cell>
                    <flux:table.cell>{{ $directive->created_at?->diffForHumans(short: true) }}</flux:table.cell>
                    <flux:table.cell>{{ $directive->completed_at?->diffForHumans(short: true) ?? '—' }}</flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="7">{{ __('No directives yet.') }}</flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>
</div>
