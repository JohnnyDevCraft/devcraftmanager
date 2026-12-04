<?php

use App\Enums\DirectiveType;
use App\Livewire\Concerns\QueuesDirectives;
use App\Models\Feature;
use App\Models\FeatureDoc;
use Flux\Flux;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Title('Feature')] class extends Component {
    use AuthorizesRequests, QueuesDirectives;

    public Feature $feature;

    #[Url]
    public string $tab = 'overview';

    #[Url]
    public string $doc = '';

    public bool $viewSource = false;

    public string $modalAction = '';

    public string $instructions = '';

    public string $targetStatus = '';

    public function mount(Feature $feature): void
    {
        $this->authorize('view', $feature->installation);

        $this->feature = $feature->load(['installation', 'project', 'workItem', 'repo.repoGroup']);
    }

    #[Computed]
    public function canManage(): bool
    {
        return Gate::allows('manage', $this->feature->installation);
    }

    #[Computed]
    public function documents()
    {
        return $this->feature->docs()
            ->select(['id', 'feature_id', 'type', 'file_name', 'content_size_bytes', 'synced_at', 'updated_at'])
            ->orderBy('type')
            ->get();
    }

    #[Computed]
    public function selectedDocument(): ?FeatureDoc
    {
        if ($this->doc === '') {
            return null;
        }

        return $this->feature->docs()->find($this->doc);
    }

    #[Computed]
    public function logs()
    {
        return $this->feature->logs()->orderByDesc('log_date')->get();
    }

    #[Computed]
    public function history()
    {
        return $this->feature->workflowHistory()->latest('observed_at')->limit(50)->get();
    }

    #[Computed]
    public function directiveHistory()
    {
        return $this->feature->directives()->with('issuedBy')->latest('created_at')->limit(50)->get();
    }

    public function requestRun(): void
    {
        $this->queueDirective($this->feature->installation, DirectiveType::RunFeature, [
            'expected_status' => $this->feature->status->value,
        ], feature: $this->feature);
    }

    public function unblock(): void
    {
        $this->queueDirective($this->feature->installation, DirectiveType::UnblockFeature, [
            'expected_status' => $this->feature->status->value,
        ], feature: $this->feature);
    }

    public function complete(): void
    {
        $this->queueDirective($this->feature->installation, DirectiveType::CompleteFeature, [
            'expected_status' => $this->feature->status->value,
        ], feature: $this->feature);
    }

    public function openModal(string $action): void
    {
        $this->modalAction = $action;
        $this->instructions = '';
        $this->targetStatus = '';

        Flux::modal('feature-action')->show();
    }

    public function submitModal(): void
    {
        $queued = match ($this->modalAction) {
            'comment' => $this->queueDirective($this->feature->installation, DirectiveType::AddFeatureComment, [
                'instructions' => $this->instructions,
            ], feature: $this->feature),
            'instructions' => $this->queueDirective($this->feature->installation, DirectiveType::ProvideInstructions, [
                'instructions' => $this->instructions,
            ], feature: $this->feature),
            'move' => $this->queueDirective($this->feature->installation, DirectiveType::MoveFeature, [
                'target_status' => $this->targetStatus,
                'instructions' => $this->instructions ?: null,
                'expected_status' => $this->feature->status->value,
            ], feature: $this->feature),
            'return' => $this->queueDirective($this->feature->installation, DirectiveType::ReturnFeature, [
                'target_status' => $this->targetStatus,
                'instructions' => $this->instructions ?: null,
                'expected_status' => $this->feature->status->value,
            ], feature: $this->feature),
            default => false,
        };

        if ($queued) {
            Flux::modal('feature-action')->close();
        }
    }
}; ?>

<div class="w-full">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div class="flex min-w-0 flex-wrap items-center gap-3">
            <flux:heading size="xl" class="truncate">{{ $feature->name }}</flux:heading>
            <flux:badge :color="\App\Support\StatusColor::feature($feature->status)">{{ $feature->status->value }}</flux:badge>
            @if ($feature->is_active && $feature->installation->isOnline())
                <flux:badge color="amber" icon="bolt">{{ __('Processing') }}</flux:badge>
            @endif
            @if ($feature->run_requested)
                <flux:badge color="blue">{{ __('Run requested') }}</flux:badge>
            @endif
        </div>

        @if ($this->canManage)
            <div class="flex flex-wrap gap-2">
                <flux:button size="sm" variant="primary" icon="play" wire:click="requestRun">{{ __('Run') }}</flux:button>
                <flux:button size="sm" variant="outline" wire:click="openModal('move')">{{ __('Move') }}</flux:button>
                <flux:button size="sm" variant="outline" wire:click="openModal('return')">{{ __('Return') }}</flux:button>
                @if ($feature->isBlocked())
                    <flux:button size="sm" variant="outline" wire:click="unblock">{{ __('Unblock') }}</flux:button>
                @endif
                <flux:button size="sm" variant="outline" wire:click="complete">{{ __('Complete') }}</flux:button>
                <flux:button size="sm" variant="outline" wire:click="openModal('comment')">{{ __('Comment') }}</flux:button>
                <flux:button size="sm" variant="outline" wire:click="openModal('instructions')">{{ __('Instructions') }}</flux:button>
            </div>
        @endif
    </div>

    <flux:text class="mb-4 text-sm">
        <a href="{{ route('installations.show', $feature->installation) }}" wire:navigate class="text-blue-600 dark:text-blue-400">{{ $feature->installation->name }}</a>
        · <a href="{{ route('work-items.show', $feature->workItem) }}" wire:navigate class="text-blue-600 dark:text-blue-400">{{ $feature->workItem?->display_number }}</a>
        · <a href="{{ route('projects.show', $feature->project) }}" wire:navigate class="text-blue-600 dark:text-blue-400">{{ $feature->project?->name }}</a>
        · {{ __('Synced :time', ['time' => $feature->synced_at?->diffForHumans() ?? __('never')]) }}
    </flux:text>

    <flux:navbar class="mb-6 border-b border-zinc-200 dark:border-zinc-700">
        @foreach (['overview' => __('Overview'), 'documents' => __('Documents'), 'logs' => __('Comments & Logs'), 'history' => __('History')] as $key => $label)
            <flux:navbar.item href="#" wire:click.prevent="$set('tab', '{{ $key }}')" :current="$tab === $key">{{ $label }}</flux:navbar.item>
        @endforeach
    </flux:navbar>

    @if ($tab === 'overview')
        <div class="grid gap-6 lg:grid-cols-2">
            <div class="rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-700 dark:bg-zinc-900">
                <flux:heading size="lg" class="mb-2">{{ __('Description') }}</flux:heading>
                <x-markdown :content="$feature->description" />
            </div>
            <div class="rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-700 dark:bg-zinc-900">
                <flux:heading size="lg" class="mb-2">{{ __('Details') }}</flux:heading>
                <dl class="grid grid-cols-[auto_1fr] gap-x-6 gap-y-2 text-sm">
                    <dt class="text-zinc-500 dark:text-zinc-400">{{ __('Repository') }}</dt>
                    <dd><code class="text-xs">{{ $feature->repo?->folder_name ?? '—' }}</code></dd>
                    <dt class="text-zinc-500 dark:text-zinc-400">{{ __('Repository Group') }}</dt>
                    <dd>{{ $feature->repoGroup()?->name ?? '—' }}</dd>
                    <dt class="text-zinc-500 dark:text-zinc-400">{{ __('Branch') }}</dt>
                    <dd>
                        @if ($feature->branch)
                            <code class="text-xs break-all">{{ $feature->branch }}</code>
                        @else
                            —
                        @endif
                    </dd>
                    <dt class="text-zinc-500 dark:text-zinc-400">{{ __('Pull request') }}</dt>
                    <dd>
                        @if ($feature->pull_request_url)
                            <a href="{{ $feature->pull_request_url }}" target="_blank" rel="noopener noreferrer" class="text-blue-600 underline dark:text-blue-400 break-all">{{ $feature->pull_request_url }}</a>
                        @else
                            —
                        @endif
                    </dd>
                    <dt class="text-zinc-500 dark:text-zinc-400">{{ __('Started') }}</dt>
                    <dd>{{ $feature->start_date?->toDayDateTimeString() }}</dd>
                    <dt class="text-zinc-500 dark:text-zinc-400">{{ __('In current stage') }}</dt>
                    <dd>{{ $feature->timeInCurrentStage() }}</dd>
                    @if ($feature->complete_date)
                        <dt class="text-zinc-500 dark:text-zinc-400">{{ __('Completed') }}</dt>
                        <dd>{{ $feature->complete_date->toDayDateTimeString() }}</dd>
                    @endif
                </dl>
            </div>
        </div>
    @elseif ($tab === 'documents')
        <div class="grid gap-6 lg:grid-cols-[16rem_1fr]">
            <div class="space-y-1">
                @forelse ($this->documents as $document)
                    <button
                        type="button"
                        wire:click="$set('doc', '{{ $document->id }}')"
                        class="w-full rounded-lg border p-2 text-start text-sm transition {{ $doc === $document->id ? 'border-zinc-400 bg-zinc-100 dark:border-zinc-500 dark:bg-zinc-800' : 'border-zinc-200 hover:border-zinc-300 dark:border-zinc-700' }}"
                        wire:key="doc-{{ $document->id }}"
                    >
                        <div class="font-medium">{{ $document->type->value }}</div>
                        <div class="text-xs text-zinc-500 dark:text-zinc-400">
                            @if ($document->file_name)
                                <span class="break-all">{{ $document->file_name }}</span> ·
                            @endif
                            {{ Number::fileSize($document->content_size_bytes) }}
                        </div>
                    </button>
                @empty
                    <flux:text class="text-sm">{{ __('No documents synchronized yet.') }}</flux:text>
                @endforelse
            </div>

            <div class="min-w-0 rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-700 dark:bg-zinc-900">
                @if ($this->selectedDocument)
                    <div class="mb-3 flex flex-wrap items-center justify-between gap-2 border-b border-zinc-200 pb-3 dark:border-zinc-700">
                        <div>
                            <flux:heading size="lg">{{ $this->selectedDocument->type->value }}</flux:heading>
                            <flux:text class="text-xs">
                                {{ __('Synced :time', ['time' => $this->selectedDocument->synced_at?->diffForHumans()]) }}
                                · {{ Number::fileSize($this->selectedDocument->content_size_bytes) }}
                                · <code class="text-[0.65rem]">{{ Str::limit($this->selectedDocument->content_hash, 16, '…') }}</code>
                                @if ($this->selectedDocument->synced_at?->lt(now()->subMinutes((int) config('devcraft.stale_after_minutes'))) && ! $feature->installation->isOnline())
                                    <flux:badge size="sm" color="amber">{{ __('May be stale') }}</flux:badge>
                                @endif
                            </flux:text>
                        </div>
                        <div class="flex items-center gap-2" x-data>
                            <flux:button size="xs" variant="outline" wire:click="$toggle('viewSource')">
                                {{ $viewSource ? __('Rendered') : __('Source') }}
                            </flux:button>
                            <flux:button size="xs" variant="outline" icon="clipboard"
                                x-on:click="navigator.clipboard.writeText($refs.docsource.textContent); $flux.toast('{{ __('Copied to clipboard') }}')">
                                {{ __('Copy') }}
                            </flux:button>
                        </div>
                    </div>

                    <pre x-ref="docsource" class="hidden">{{ $this->selectedDocument->contents }}</pre>

                    @if ($viewSource || $this->selectedDocument->type->value === 'Attachment')
                        <pre class="max-h-[32rem] overflow-auto rounded-lg bg-zinc-100 p-3 text-xs whitespace-pre-wrap dark:bg-zinc-800">{{ $this->selectedDocument->contents }}</pre>
                    @else
                        <div class="max-h-[32rem] overflow-y-auto">
                            <x-markdown :content="$this->selectedDocument->contents" />
                        </div>
                    @endif
                @else
                    <flux:text class="text-sm">{{ __('Select a document to view its contents. Documents are read-only in Manager.') }}</flux:text>
                @endif
            </div>
        </div>
    @elseif ($tab === 'logs')
        <div class="space-y-3">
            @forelse ($this->logs as $log)
                <div class="rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-700 dark:bg-zinc-900" wire:key="log-{{ $log->id }}">
                    <div class="flex flex-wrap items-center gap-2 text-sm">
                        <flux:badge size="sm" :color="match ($log->type->value) {
                            'Block' => 'red',
                            'Complete' => 'green',
                            'Start' => 'blue',
                            default => 'zinc',
                        }">{{ $log->type->value }}</flux:badge>
                        <flux:badge size="sm" :color="\App\Support\StatusColor::feature($log->status)">{{ $log->status->value }}</flux:badge>
                        @if ($log->author_name)
                            <span class="text-xs text-zinc-500 dark:text-zinc-400">{{ $log->author_name }}@if ($log->author_type) ({{ $log->author_type }})@endif</span>
                        @endif
                        <flux:text class="ms-auto text-xs">{{ $log->log_date?->toDayDateTimeString() ?? __('Unknown time') }}</flux:text>
                    </div>
                    @if (filled($log->content))
                        <div class="mt-2"><x-markdown :content="$log->content" /></div>
                    @endif
                </div>
            @empty
                <flux:text class="text-sm">{{ __('No comments or workflow logs synchronized yet.') }}</flux:text>
            @endforelse
        </div>
    @elseif ($tab === 'history')
        <div class="grid gap-6 lg:grid-cols-2">
            <div class="rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-700 dark:bg-zinc-900">
                <flux:heading size="lg" class="mb-3">{{ __('Workflow Transitions') }}</flux:heading>
                <div class="space-y-2 text-sm">
                    @forelse ($this->history as $entry)
                        <div class="flex items-center justify-between gap-2">
                            <span>{{ $entry->previous_status ? $entry->previous_status.' → ' : '' }}{{ $entry->new_status }}</span>
                            <flux:text class="text-xs">
                                {{ ($entry->occurred_at ?? $entry->observed_at)?->diffForHumans() }}
                                @if ($entry->occurred_at === null)
                                    ({{ __('observed') }})
                                @endif
                            </flux:text>
                        </div>
                    @empty
                        <flux:text class="text-sm">{{ __('No transitions observed yet.') }}</flux:text>
                    @endforelse
                </div>
            </div>

            <div class="rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-700 dark:bg-zinc-900">
                <flux:heading size="lg" class="mb-3">{{ __('Directives') }}</flux:heading>
                <div class="space-y-2 text-sm">
                    @forelse ($this->directiveHistory as $directive)
                        <div class="flex items-center justify-between gap-2" title="{{ Str::limit($directive->last_error, 300) }}">
                            <span>{{ $directive->type->value }} · {{ $directive->issuedBy?->name }}</span>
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
    @endif

    <flux:modal name="feature-action" class="w-full max-w-md">
        <div class="space-y-4">
            <flux:heading size="lg">
                {{ match ($modalAction) {
                    'comment' => __('Add comment'),
                    'instructions' => __('Provide instructions'),
                    'move' => __('Move feature'),
                    'return' => __('Return feature'),
                    default => __('Feature action'),
                } }}
            </flux:heading>

            @if (in_array($modalAction, ['move', 'return'], true))
                <flux:select wire:model="targetStatus" :label="__('Target status')" :placeholder="__('Choose status…')">
                    @foreach (\App\Enums\FeatureStatus::lifecycleStatuses() as $status)
                        <flux:select.option value="{{ $status->value }}">{{ $status->value }}</flux:select.option>
                    @endforeach
                </flux:select>
            @endif

            <flux:textarea
                wire:model="instructions"
                :label="in_array($modalAction, ['move', 'return'], true) ? __('Instructions (optional)') : __('Message')"
                rows="5"
            />

            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button variant="primary" wire:click="submitModal">{{ __('Queue directive') }}</flux:button>
            </div>
        </div>
    </flux:modal>
</div>
