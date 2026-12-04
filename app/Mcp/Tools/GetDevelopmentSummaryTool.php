<?php

namespace App\Mcp\Tools;

use App\Enums\WorkItemStatus;
use App\Models\Feature;
use App\Models\User;
use App\Models\WorkItem;
use App\Services\DashboardService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;

class GetDevelopmentSummaryTool extends BaseTool
{
    protected string $name = 'get_development_summary';

    protected string $description = 'Summarize development activity: counts of active and blocked work across all your installations, or one installation when system_id is given, including features per workflow status.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'system_id' => $schema->string()->description('Optional installation id to scope the summary to one system.'),
        ];
    }

    protected function execute(Request $request, User $user): Response|ResponseFactory
    {
        $validated = $request->validate(['system_id' => ['nullable', 'uuid']]);

        $ids = isset($validated['system_id'])
            ? collect([$this->installationFor($user, $validated['system_id'])->id])
            : $this->visibleInstallationIds($user);

        $featuresByStatus = Feature::query()
            ->whereIn('installation_id', $ids)
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        return Response::structured([
            'metrics' => app(DashboardService::class)->globalMetrics($user),
            'scope' => isset($validated['system_id']) ? 'system' : 'global',
            'work_items' => [
                'active' => WorkItem::query()->whereIn('installation_id', $ids)->whereIn('status', WorkItemStatus::activeStatuses())->count(),
                'blocked' => WorkItem::query()->whereIn('installation_id', $ids)->where('status', WorkItemStatus::Blocked)->count(),
            ],
            'features_by_status' => $featuresByStatus->all(),
        ]);
    }
}
