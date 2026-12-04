<?php

use App\Enums\DirectiveType;
use App\Livewire\Concerns\QueuesDirectives;
use App\Models\WorkItem;
use Flux\Flux;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Work Item')] class extends Component {
    use AuthorizesRequests, QueuesDirectives;

    public WorkItem $workItem;

    public string $instructions = '';

    public function mount(WorkItem $workItem): void
    {
        $this->authorize('view', $workItem->installation);

        $this->workItem = $workItem->load([
            'installation',
            'workItemProjects.project',
            'features.project',
            'features.repo.repoGroup',
        ]);
    }

    #[Computed]
    public function canManage(): bool
    {
        return Gate::allows('manage', $this->workItem->installation);
    }

    #[Computed]
    public function history()
    {
        return $this->workItem->workflowHistory()->latest('observed_at')->limit(50)->get();
    }

    #[Computed]
    public function directiveHistory()
    {
        return $this->workItem->directives()->with('issuedBy')->latest('created_at')->limit(50)->get();
    }

    public function markReady(): void
    {
        $this->queueDirective($this->workItem->installation, DirectiveType::MarkWorkItemReady, [
            'expected_status' => $this->workItem->status->value,
        ], workItem: $this->workItem);
    }

    public function rerunInit(): void
    {
        $this->queueDirective($this->workItem->installation, DirectiveType::RerunWorkItemInit, [], workItem: $this->workItem);
    }

    public function dismissError(): void
    {
        $this->queueDirective($this->workItem->installation, DirectiveType::DismissWorkItemError, [], workItem: $this->workItem);
    }

    public function provideInstructions(): void
    {
        $this->validate(['instructions' => ['required', 'string', 'max:20000']]);

        if ($this->queueDirective($this->workItem->installation, DirectiveType::ProvideInstructions, [
            'instructions' => $this->instructions,
        ], workItem: $this->workItem)) {
            $this->instructions = '';
            Flux::modal('work-item-instructions')->close();
        }
    }
}; ?>

<div class="w-full">
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-3">
            <flux:heading size="xl">{{ $workItem->display_number }} · {{ $workItem->name }}</flux:heading>
            <flux:badge :color="\App\Support\StatusColor::workItem($workItem->status)">{{ $workItem->status->value }}</flux:badge>
        </div>

        @if ($this->canManage)
            <div class="flex flex-wrap gap-2">
                @if ($workItem->status->value === 'Unapproved')
                    <flux:button size="sm" variant="primary" wire:click="markReady">{{ __('Mark Ready') }}</flux:button>
                @endif
                <flux:button size="sm" variant="outline" wire:click="rerunInit">{{ __('Rerun Work Init') }}</flux:button>
                <flux:modal.trigger name="work-item-instructions">
                    <flux:button size="sm" variant="outline">{{ __('Provide instructions') }}</flux:button>
                </flux:modal.trigger>
            </div>
        @endif
    </div>

    <flux:text class="mb-6 text-sm">
        <a href="{{ route('installations.show', $workItem->installation) }}" wire:navigate class="text-blue-600 dark:text-blue-400">{{ $workItem->installation->name }}</a>
        · {{ $workItem->system->value }}
        · {{ __('Automation: :level', ['level' => $workItem->automation_level->value]) }}
        @if ($workItem->external_url)
            · <a href="{{ $workItem->external_url }}" target="_blank" rel="noopener noreferrer" class="text-blue-600 underline dark:text-blue-400">{{ $workItem->external_id ?? __('External tracker') }}</a>
        @elseif ($workItem->external_id)
            · {{ $workItem->external_id }}
        @endif
    </flux:text>

    @if ($workItem->hasActiveError())
        <flux:callout icon="exclamation-triangle" color="red" class="mb-6">
            <flux:callout.heading>{{ __('Last error · :time', ['time' => $workItem->last_error_at?->diffForHumans() ?? '']) }}</flux:callout.heading>
            <flux:callout.text class="max-h-40 overflow-y-auto break-words whitespace-pre-wrap">{{ $workItem->last_error }}</flux:callout.text>
            @if ($this->canManage)
                <x-slot name="actions">
                    <flux:button size="sm" wire:click="dismissError">{{ __('Dismiss error') }}</flux:button>
                </x-slot>
            @endif
        </flux:callout>
    @endif

    <div class="grid gap-6 lg:grid-cols-2">
        <div class="space-y-6">
            @foreach ([
                [__('Description'), $workItem->description],
                [__('Reproduction Steps'), $workItem->repo_steps],
                [__('Acceptance Criteria'), $workItem->acceptance_criteria],
            ] as [$label, $content])
                @if (filled($content))
                    <div class="rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-700 dark:bg-zinc-900">
                        <flux:heading size="lg" class="mb-2">{{ $label }}</flux:heading>
                        <x-markdown :content="$content" />
                    </div>
                @endif
            @endforeach

            <div class="rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-700 dark:bg-zinc-900">
                <flux:heading size="lg" class="mb-3">{{ __('Linked Projects') }}</flux:heading>
                <div class="space-y-2">
                    @forelse ($workItem->workItemProjects as $link)
                        <div class="flex items-center justify-between gap-2 text-sm">
                            <a href="{{ route('projects.show', $link->project) }}" wire:navigate class="text-blue-600 dark:text-blue-400">{{ $link->project->name }}</a>
                            <div class="flex items-center gap-2">
                                <flux:badge size="sm" :color="$link->writes ? 'blue' : 'zinc'">
                                    {{ $link->writes ? __('Writes') : __('Reference Only') }}
                                </flux:badge>
                                <flux:text class="text-xs">{{ __('Added by :source', ['source' => $link->added_by->value]) }}</flux:text>
                                @if ($link->changed_by_agent)
                                    <flux:badge size="sm" color="purple">{{ __('Changed by agent') }}</flux:badge>
                                @endif
                            </div>
                        </div>
                    @empty
                        <flux:text class="text-sm">{{ __('No linked projects.') }}</flux:text>
                    @endforelse
                </div>
            </div>

            <div class="rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-700 dark:bg-zinc-900">
                <flux:heading size="lg" class="mb-3">{{ __('Features') }}</flux:heading>
                <div class="space-y-2">
                    @forelse ($workItem->features as $feature)
                        <div class="flex flex-wrap items-center justify-between gap-2 text-sm">
                            <a href="{{ route('features.show', $feature) }}" wire:navigate class="truncate text-blue-600 dark:text-blue-400">{{ $feature->name }}</a>
                            <div class="flex items-center gap-2">
                                <flux:badge size="sm" :color="\App\Support\StatusColor::feature($feature->status)">{{ $feature->status->value }}</flux:badge>
                                @if ($feature->repoGroup())
                                    <flux:text class="text-xs">{{ $feature->repoGroup()->name }}</flux:text>
                                @endif
                                @if ($feature->branch)
                                    <code class="max-w-48 truncate rounded bg-zinc-100 px-1 text-xs dark:bg-zinc-800" title="{{ $feature->branch }}">{{ $feature->branch }}</code>
                                @endif
                            </div>
                        </div>
                    @empty
                        <flux:text class="text-sm">{{ __('No features yet.') }}</flux:text>
                    @endforelse
                </div>
            </div>
        </div>

        <div class="space-y-6">
            <div class="rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-700 dark:bg-zinc-900">
                <flux:heading size="lg" class="mb-3">{{ __('Workflow History') }}</flux:heading>
                <div class="space-y-2 text-sm">
                    @forelse ($this->history as $entry)
                        <div class="flex items-center justify-between gap-2">
                            <span>{{ $entry->previous_status ? $entry->previous_status.' → ' : '' }}{{ $entry->new_status }}</span>
                            <flux:text class="text-xs">{{ ($entry->occurred_at ?? $entry->observed_at)?->diffForHumans() }}</flux:text>
                        </div>
                    @empty
                        <flux:text class="text-sm">{{ __('No transitions observed yet.') }}</flux:text>
                    @endforelse
                </div>
            </div>

            <div class="rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-700 dark:bg-zinc-900">
                <flux:heading size="lg" class="mb-3">{{ __('Directive History') }}</flux:heading>
                <div class="space-y-2 text-sm">
                    @forelse ($this->directiveHistory as $directive)
                        <div class="flex items-center justify-between gap-2">
                            <span>{{ $directive->type->value }}</span>
                            <div class="flex items-center gap-2">
                                <flux:badge size="sm" :color="\App\Support\StatusColor::directive($directive->status)">{{ $directive->status->value }}</flux:badge>
                                <flux:text class="text-xs">{{ $directive->created_at?->diffForHumans(short: true) }}</flux:text>
                            </div>
                        </div>
                    @empty
                        <flux:text class="text-sm">{{ __('No directives yet.') }}</flux:text>
                    @endforelse
                </div>
            </div>
        </div>
    </div>

    <flux:modal name="work-item-instructions" class="w-full max-w-md">
        <div class="space-y-4">
            <flux:heading size="lg">{{ __('Provide instructions') }}</flux:heading>
            <flux:textarea wire:model="instructions" :label="__('Instructions')" rows="5" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button variant="primary" wire:click="provideInstructions">{{ __('Queue directive') }}</flux:button>
            </div>
        </div>
    </flux:modal>
</div>
