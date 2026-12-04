<?php

use App\Models\Installation;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Repository Groups')] class extends Component {
    use AuthorizesRequests;

    public Installation $installation;

    public function mount(Installation $installation): void
    {
        $this->authorize('view', $installation);
        $this->installation = $installation;
    }

    #[Computed]
    public function repoGroups()
    {
        return $this->installation->repoGroups()
            ->withCount('repos')
            ->orderBy('sort_order')
            ->get();
    }
}; ?>

<div class="w-full">
    @include('partials.installation-nav', ['installation' => $installation])

    <flux:table>
        <flux:table.columns>
            <flux:table.column>{{ __('Order') }}</flux:table.column>
            <flux:table.column>{{ __('Name') }}</flux:table.column>
            <flux:table.column>{{ __('Path') }}</flux:table.column>
            <flux:table.column>{{ __('For PRs') }}</flux:table.column>
            <flux:table.column>{{ __('Repositories') }}</flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @forelse ($this->repoGroups as $group)
                <flux:table.row wire:key="group-{{ $group->id }}">
                    <flux:table.cell>{{ $group->sort_order }}</flux:table.cell>
                    <flux:table.cell class="font-medium">{{ $group->name }}</flux:table.cell>
                    <flux:table.cell><code class="text-xs">{{ $group->path ?? __('(restricted)') }}</code></flux:table.cell>
                    <flux:table.cell>
                        @if ($group->for_prs)
                            <flux:badge size="sm" color="blue">{{ __('PRs') }}</flux:badge>
                        @endif
                    </flux:table.cell>
                    <flux:table.cell>{{ $group->repos_count }}</flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="5">{{ __('No repository groups synchronized yet.') }}</flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>
</div>
