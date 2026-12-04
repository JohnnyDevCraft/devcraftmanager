<?php

use App\Livewire\Concerns\ResolvesBlockers;
use App\Models\Installation;
use App\Services\BlockerService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Blocked Work')] class extends Component {
    use AuthorizesRequests, ResolvesBlockers;

    public Installation $installation;

    public function mount(Installation $installation): void
    {
        $this->authorize('view', $installation);
        $this->installation = $installation;
    }

    #[Computed]
    public function blockedWorkItems()
    {
        return app(BlockerService::class)->blockedWorkItems(collect([$this->installation->id]));
    }

    #[Computed]
    public function blockedFeatures()
    {
        return app(BlockerService::class)->blockedFeatures(collect([$this->installation->id]));
    }

    #[Computed]
    public function failedCleanups()
    {
        return app(BlockerService::class)->failedRepoCleanups(collect([$this->installation->id]));
    }
}; ?>

<div class="w-full">
    @include('partials.installation-nav', ['installation' => $installation])

    @include('partials.blocked-work', [
        'blockedWorkItems' => $this->blockedWorkItems,
        'blockedFeatures' => $this->blockedFeatures,
        'failedCleanups' => $this->failedCleanups,
        'showInstallation' => false,
    ])
</div>
