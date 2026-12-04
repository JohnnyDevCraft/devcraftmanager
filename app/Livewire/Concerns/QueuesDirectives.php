<?php

namespace App\Livewire\Concerns;

use App\Enums\DirectiveSource;
use App\Enums\DirectiveType;
use App\Models\Feature;
use App\Models\Installation;
use App\Models\WorkItem;
use App\Services\Directives\DirectiveService;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Shared directive-queueing behaviour for Livewire pages. The web dashboard
 * and MCP tools both funnel into DirectiveService, so validation and
 * authorization stay identical everywhere.
 */
trait QueuesDirectives
{
    /**
     * @param  array<string, mixed>  $options
     */
    protected function queueDirective(
        Installation $installation,
        DirectiveType $type,
        array $options = [],
        ?WorkItem $workItem = null,
        ?Feature $feature = null,
    ): bool {
        Gate::authorize('manage', $installation);

        try {
            app(DirectiveService::class)->queue($installation, Auth::user(), $type, DirectiveSource::Web, [
                ...$options,
                'work_item' => $workItem,
                'feature' => $feature,
            ]);
        } catch (ValidationException $exception) {
            Flux::toast(variant: 'danger', text: collect($exception->errors())->flatten()->first());

            return false;
        }

        Flux::toast(variant: 'success', text: __('Directive queued for the DevCraft service.'));

        return true;
    }
}
