<?php

use App\Models\Installation;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Synchronization History')] class extends Component {
    use AuthorizesRequests, WithPagination;

    public Installation $installation;

    public function mount(Installation $installation): void
    {
        $this->authorize('view', $installation);
        $this->installation = $installation;
    }

    #[Computed]
    public function sessions()
    {
        return $this->installation->syncSessions()
            ->withCount('batches')
            ->latest('started_at')
            ->paginate(25);
    }

    #[Computed]
    public function cursors()
    {
        return $this->installation->syncCursors()->orderBy('entity_type')->get();
    }
}; ?>

<div class="w-full">
    @include('partials.installation-nav', ['installation' => $installation])

    <div class="mb-6 rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-700 dark:bg-zinc-900">
        <flux:heading size="lg" class="mb-3">{{ __('Cursors') }}</flux:heading>
        <div class="grid gap-2 text-sm sm:grid-cols-2 lg:grid-cols-4">
            @forelse ($this->cursors as $cursor)
                <div class="rounded-lg border border-zinc-200 p-2 dark:border-zinc-700">
                    <div class="font-medium">{{ $cursor->entity_type }}</div>
                    <flux:text class="text-xs">{{ __('Revision :rev', ['rev' => $cursor->last_applied_revision]) }}</flux:text>
                    <flux:text class="text-xs">
                        {{ $cursor->last_incremental_sync_at?->diffForHumans() ?? $cursor->last_full_sync_at?->diffForHumans() ?? __('Never') }}
                    </flux:text>
                </div>
            @empty
                <flux:text class="text-sm">{{ __('No synchronization cursors yet.') }}</flux:text>
            @endforelse
        </div>
    </div>

    <flux:table :paginate="$this->sessions">
        <flux:table.columns>
            <flux:table.column>{{ __('Type') }}</flux:table.column>
            <flux:table.column>{{ __('Status') }}</flux:table.column>
            <flux:table.column>{{ __('Batches') }}</flux:table.column>
            <flux:table.column>{{ __('Received') }}</flux:table.column>
            <flux:table.column>{{ __('Created') }}</flux:table.column>
            <flux:table.column>{{ __('Updated') }}</flux:table.column>
            <flux:table.column>{{ __('Deleted') }}</flux:table.column>
            <flux:table.column>{{ __('Started') }}</flux:table.column>
            <flux:table.column>{{ __('Duration') }}</flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @forelse ($this->sessions as $session)
                <flux:table.row wire:key="session-{{ $session->id }}">
                    <flux:table.cell>{{ $session->sync_type->value }}</flux:table.cell>
                    <flux:table.cell>
                        <flux:badge size="sm" :color="match ($session->status->value) {
                            'Completed' => 'green',
                            'Failed' => 'red',
                            'Partial' => 'amber',
                            default => 'zinc',
                        }" title="{{ Str::limit($session->error_message, 300) }}">
                            {{ $session->status->value }}
                        </flux:badge>
                    </flux:table.cell>
                    <flux:table.cell>{{ $session->batches_count }}</flux:table.cell>
                    <flux:table.cell>{{ $session->records_received }}</flux:table.cell>
                    <flux:table.cell>{{ $session->records_created }}</flux:table.cell>
                    <flux:table.cell>{{ $session->records_updated }}</flux:table.cell>
                    <flux:table.cell>{{ $session->records_deleted }}</flux:table.cell>
                    <flux:table.cell>{{ $session->started_at?->diffForHumans(short: true) }}</flux:table.cell>
                    <flux:table.cell>
                        {{ $session->completed_at ? $session->started_at->diffForHumans($session->completed_at, syntax: \Carbon\CarbonInterface::DIFF_ABSOLUTE, short: true) : '—' }}
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="9">{{ __('No synchronization sessions yet.') }}</flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>
</div>
