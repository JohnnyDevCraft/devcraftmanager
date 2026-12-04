<?php

use App\Livewire\Concerns\ResolvesBlockers;
use App\Services\BlockerService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Blocked Work')] class extends Component {
    use ResolvesBlockers;

    #[Computed]
    public function installationIds()
    {
        return app(BlockerService::class)->visibleInstallationIds(Auth::user());
    }

    #[Computed]
    public function blockedWorkItems()
    {
        return app(BlockerService::class)->blockedWorkItems($this->installationIds);
    }

    #[Computed]
    public function blockedFeatures()
    {
        return app(BlockerService::class)->blockedFeatures($this->installationIds);
    }

    #[Computed]
    public function failedCleanups()
    {
        return app(BlockerService::class)->failedRepoCleanups($this->installationIds);
    }
}; ?>

<div class="w-full">
    <flux:heading size="xl" level="1" class="dc-page-head mb-6">{{ __('Blocked Work — All Installations') }}</flux:heading>

    @include('partials.blocked-work', [
        'blockedWorkItems' => $this->blockedWorkItems,
        'blockedFeatures' => $this->blockedFeatures,
        'failedCleanups' => $this->failedCleanups,
        'showInstallation' => true,
    ])
</div>
