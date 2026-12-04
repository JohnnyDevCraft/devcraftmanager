<?php

use App\Enums\DirectiveType;
use App\Enums\FeatureStatus;
use App\Livewire\Concerns\QueuesDirectives;
use App\Models\Feature;
use App\Models\Installation;
use Flux\Flux;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Feature Board')] class extends Component {
    use AuthorizesRequests, QueuesDirectives;

    public Installation $installation;

    public string $modalAction = '';

    public string $modalFeatureId = '';

    public string $instructions = '';

    public string $targetStatus = '';

    public function mount(Installation $installation): void
    {
        $this->authorize('view', $installation);
        $this->installation = $installation;
    }

    /**
     * @return array<string, \Illuminate\Support\Collection<int, Feature>>
     */
    #[Computed]
    public function board(): array
    {
        $features = $this->installation->features()
            ->with(['project', 'workItem', 'repo.repoGroup'])
            ->whereIn('status', FeatureStatus::boardStatuses())
            ->orderBy('status_changed_at')
            ->get()
            ->groupBy(fn (Feature $feature): string => $feature->status->value);

        return collect(FeatureStatus::boardStatuses())
            ->mapWithKeys(fn (FeatureStatus $status): array => [
                $status->value => $features->get($status->value) ?? collect(),
            ])
            ->all();
    }

    #[Computed]
    public function canManage(): bool
    {
        return Gate::allows('manage', $this->installation);
    }

    public function requestRun(string $featureId): void
    {
        $feature = $this->feature($featureId);

        if ($this->queueDirective($this->installation, DirectiveType::RunFeature, [
            'expected_status' => $feature->status->value,
        ], feature: $feature)) {
            unset($this->board);
        }
    }

    public function unblock(string $featureId): void
    {
        $feature = $this->feature($featureId);

        $this->queueDirective($this->installation, DirectiveType::UnblockFeature, [
            'expected_status' => $feature->status->value,
        ], feature: $feature);
    }

    public function complete(string $featureId): void
    {
        $feature = $this->feature($featureId);

        $this->queueDirective($this->installation, DirectiveType::CompleteFeature, [
            'expected_status' => $feature->status->value,
        ], feature: $feature);
    }

    public function openModal(string $action, string $featureId): void
    {
        $this->modalAction = $action;
        $this->modalFeatureId = $featureId;
        $this->instructions = '';
        $this->targetStatus = '';

        Flux::modal('feature-action')->show();
    }

    public function submitModal(): void
    {
        $feature = $this->feature($this->modalFeatureId);

        $queued = match ($this->modalAction) {
            'comment' => $this->queueDirective($this->installation, DirectiveType::AddFeatureComment, [
                'instructions' => $this->instructions,
            ], feature: $feature),
            'instructions' => $this->queueDirective($this->installation, DirectiveType::ProvideInstructions, [
                'instructions' => $this->instructions,
            ], feature: $feature),
            'move' => $this->queueDirective($this->installation, DirectiveType::MoveFeature, [
                'target_status' => $this->targetStatus,
                'instructions' => $this->instructions ?: null,
                'expected_status' => $feature->status->value,
            ], feature: $feature),
            'return' => $this->queueDirective($this->installation, DirectiveType::ReturnFeature, [
                'target_status' => $this->targetStatus,
                'instructions' => $this->instructions ?: null,
                'expected_status' => $feature->status->value,
            ], feature: $feature),
            default => false,
        };

        if ($queued) {
            Flux::modal('feature-action')->close();
        }
    }

    protected function feature(string $featureId): Feature
    {
        return $this->installation->features()->findOrFail($featureId);
    }
}; ?>

<div class="w-full">
    @include('partials.installation-nav', ['installation' => $installation])

    <div class="flex gap-4 overflow-x-auto pb-4">
        @foreach ($this->board as $status => $features)
            @php $statusEnum = \App\Enums\FeatureStatus::from($status); @endphp
            <div @class(['dc-column w-72 shrink-0', 'dc-column-blocked' => $statusEnum === \App\Enums\FeatureStatus::Blocked])>
                <div class="dc-column-head">
                    <flux:badge size="sm" :color="\App\Support\StatusColor::feature($statusEnum)">{{ $status }}</flux:badge>
                    <flux:text class="text-xs">{{ $features->count() }}</flux:text>
                </div>

                <div class="dc-column-body">
                    @forelse ($features as $feature)
                        @php
                            $error = $feature->workItem?->hasActiveError() ? $feature->workItem->last_error : null;
                            $processing = $feature->is_active && $installation->isOnline();
                        @endphp
                        <div @class(['dc-card', 'dc-card-running' => $processing]) wire:key="feature-{{ $feature->id }}">
                            <div class="flex items-start justify-between gap-2">
                                @if ($processing)
                                    <span class="dc-running-dot" aria-hidden="true"></span>
                                @endif
                                <a href="{{ route('features.show', $feature) }}" wire:navigate class="dc-card-title min-w-0 flex-1">
                                    <flux:heading class="truncate">{{ $feature->name }}</flux:heading>
                                </a>
                                @if ($this->canManage)
                                    <flux:dropdown position="bottom" align="end">
                                        <flux:button icon="ellipsis-horizontal" size="xs" variant="subtle" inset="top bottom" />
                                        <flux:menu>
                                            <flux:menu.item icon="play" wire:click="requestRun('{{ $feature->id }}')">{{ __('Request run') }}</flux:menu.item>
                                            <flux:menu.item icon="arrow-right" wire:click="openModal('move', '{{ $feature->id }}')">{{ __('Move / advance') }}</flux:menu.item>
                                            <flux:menu.item icon="arrow-uturn-left" wire:click="openModal('return', '{{ $feature->id }}')">{{ __('Return') }}</flux:menu.item>
                                            @if ($feature->isBlocked())
                                                <flux:menu.item icon="lock-open" wire:click="unblock('{{ $feature->id }}')">{{ __('Unblock') }}</flux:menu.item>
                                            @endif
                                            <flux:menu.item icon="check-circle" wire:click="complete('{{ $feature->id }}')">{{ __('Complete') }}</flux:menu.item>
                                            <flux:menu.separator />
                                            <flux:menu.item icon="chat-bubble-left" wire:click="openModal('comment', '{{ $feature->id }}')">{{ __('Add comment') }}</flux:menu.item>
                                            <flux:menu.item icon="document-text" wire:click="openModal('instructions', '{{ $feature->id }}')">{{ __('Provide instructions') }}</flux:menu.item>
                                        </flux:menu>
                                    </flux:dropdown>
                                @endif
                            </div>

                            <div class="mt-2 space-y-1 text-xs text-zinc-500 dark:text-zinc-400">
                                <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                                    <span class="font-medium text-zinc-700 dark:text-zinc-300">{{ $feature->workItem?->display_number }}</span>
                                    <span class="truncate">{{ $feature->project?->name }}</span>
                                </div>
                                @if ($feature->repoGroup() || $feature->branch)
                                    <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                                        @if ($feature->repoGroup())
                                            <span>{{ $feature->repoGroup()->name }}</span>
                                        @endif
                                        @if ($feature->branch)
                                            <code class="max-w-full truncate bg-dc-purple/30 px-1" title="{{ $feature->branch }}">{{ $feature->branch }}</code>
                                        @endif
                                    </div>
                                @endif
                                <div>{{ __('In stage :time', ['time' => $feature->timeInCurrentStage()]) }}</div>
                            </div>

                            <div class="mt-2 flex flex-wrap gap-1">
                                @if ($processing)
                                    <flux:badge size="sm" color="amber" icon="bolt">{{ __('Processing') }}</flux:badge>
                                @endif
                                @if ($feature->run_requested)
                                    <flux:badge size="sm" color="blue">{{ __('Run requested') }}</flux:badge>
                                @endif
                                @if ($feature->isBlocked())
                                    <flux:badge size="sm" color="red">{{ __('Blocked') }}</flux:badge>
                                @endif
                            </div>

                            @if ($error)
                                <div class="mt-2 max-h-16 overflow-hidden dc-error-block p-2 text-xs break-words" title="{{ Str::limit($error, 1000) }}">
                                    {{ Str::limit($error, 160) }}
                                </div>
                            @endif
                        </div>
                    @empty
                        <div class="dc-empty p-4 text-xs">
                            {{ __('Empty') }}
                        </div>
                    @endforelse
                </div>
            </div>
        @endforeach
    </div>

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
