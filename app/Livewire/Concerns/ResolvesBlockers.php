<?php

namespace App\Livewire\Concerns;

use App\Enums\DirectiveType;
use App\Models\Feature;
use App\Models\WorkItem;
use Flux\Flux;

/**
 * Shared blocker-resolution actions for the blocked-work pages. Submitting
 * instructions queues a directive; Manager then waits for DevCraft SDLC to
 * report the actual resulting workflow state, rather than keeping its own
 * blocker state.
 */
trait ResolvesBlockers
{
    use QueuesDirectives;

    public string $resolveKind = '';

    public string $resolveId = '';

    public string $resolveInstructions = '';

    public function openResolve(string $kind, string $id): void
    {
        $this->resolveKind = $kind;
        $this->resolveId = $id;
        $this->resolveInstructions = '';

        Flux::modal('resolve-blocker')->show();
    }

    public function dismissWorkItemError(string $workItemId): void
    {
        $workItem = WorkItem::query()->findOrFail($workItemId);

        $this->queueDirective(
            $workItem->installation,
            DirectiveType::DismissWorkItemError,
            [],
            workItem: $workItem,
        );
    }

    public function submitResolution(): void
    {
        $this->validate(['resolveInstructions' => ['required', 'string', 'max:20000']]);

        $queued = match ($this->resolveKind) {
            'feature' => $this->resolveFeature(),
            'work_item' => $this->resolveWorkItem(),
            default => false,
        };

        if ($queued) {
            Flux::modal('resolve-blocker')->close();
        }
    }

    protected function resolveFeature(): bool
    {
        $feature = Feature::query()->findOrFail($this->resolveId);

        return $this->queueDirective($feature->installation, DirectiveType::UnblockFeature, [
            'instructions' => $this->resolveInstructions,
            'expected_status' => $feature->status->value,
        ], feature: $feature);
    }

    protected function resolveWorkItem(): bool
    {
        $workItem = WorkItem::query()->findOrFail($this->resolveId);

        return $this->queueDirective($workItem->installation, DirectiveType::ProvideInstructions, [
            'instructions' => $this->resolveInstructions,
        ], workItem: $workItem);
    }
}
