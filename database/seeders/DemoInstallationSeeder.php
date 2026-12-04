<?php

namespace Database\Seeders;

use App\Enums\InstallationRole;
use App\Models\Directive;
use App\Models\Feature;
use App\Models\FeatureDoc;
use App\Models\FeatureLog;
use App\Models\Installation;
use App\Models\InstallationUser;
use App\Models\Project;
use App\Models\Repo;
use App\Models\RepoGroup;
use App\Models\User;
use App\Models\WorkItem;
use App\Models\WorkItemProject;
use Illuminate\Database\Seeder;

/**
 * Seeds a realistic demo DevCraft installation so the dashboard has data to
 * display before a real installation connects.
 */
class DemoInstallationSeeder extends Seeder
{
    public function run(): void
    {
        $user = User::query()->where('email', 'test@example.com')->first()
            ?? User::factory()->create(['name' => 'Test User', 'email' => 'test@example.com']);

        $installation = Installation::factory()->online()->create([
            'owner_user_id' => $user->id,
            'name' => 'Johnny’s MacBook Pro',
            'hostname' => 'johnnys-mbp.local',
            'description' => 'Primary development workstation.',
            'active_work_count' => 3,
            'active_agent_count' => 1,
        ]);

        InstallationUser::create([
            'installation_id' => $installation->id,
            'user_id' => $user->id,
            'role' => InstallationRole::Owner,
        ]);

        $project = Project::factory()->create([
            'installation_id' => $installation->id,
            'name' => 'DevCraft Manager',
            'description' => 'Centralized dashboard for DevCraft SDLC installations.',
            'remote_repo_url' => 'https://github.com/JohnnyDevCraft/DevCraft.Manager',
            'architecture' => "# Architecture\n\n- Laravel modular monolith\n- Livewire + Flux UI\n- MySQL with UUID keys",
            'discovery' => "# Discovery\n\nThe manager aggregates work from every DevCraft installation.",
            'standards' => "# Standards\n\n- PSR-12\n- Pest feature tests",
            'model' => "# Model\n\nSee data-model documentation.",
            'governance' => "# Governance\n\nNo production deploys without approval.",
        ]);

        $group = RepoGroup::factory()->create([
            'installation_id' => $installation->id,
            'name' => 'Primary Group',
            'sort_order' => 0,
        ]);

        $repo = Repo::factory()->create([
            'installation_id' => $installation->id,
            'project_id' => $project->id,
            'repo_group_id' => $group->id,
            'folder_name' => 'devcraft-manager',
        ]);

        $readyItem = WorkItem::factory()->create([
            'installation_id' => $installation->id,
            'number' => 25,
            'name' => 'Add OAuth device flow support',
            'status' => 'InProgress',
        ]);

        $blockedItem = WorkItem::factory()->withError()->create([
            'installation_id' => $installation->id,
            'number' => 26,
            'name' => 'Import Trello board into projects',
            'status' => 'Blocked',
        ]);

        foreach ([$readyItem, $blockedItem] as $workItem) {
            WorkItemProject::factory()->create([
                'installation_id' => $installation->id,
                'work_item_id' => $workItem->id,
                'project_id' => $project->id,
            ]);
        }

        $implementing = Feature::factory()->implementation()->create([
            'installation_id' => $installation->id,
            'project_id' => $project->id,
            'work_item_id' => $readyItem->id,
            'repo_id' => $repo->id,
            'name' => 'OAuth device flow',
            'branch' => 'johnny/story/WI-25-oauth-device-flow',
            'is_active' => true,
        ]);

        $blocked = Feature::factory()->blocked()->create([
            'installation_id' => $installation->id,
            'project_id' => $project->id,
            'work_item_id' => $blockedItem->id,
            'name' => 'Trello import pipeline',
            'is_active' => false,
        ]);

        FeatureDoc::factory()->create([
            'installation_id' => $installation->id,
            'feature_id' => $implementing->id,
            'type' => 'Spec',
        ]);

        FeatureDoc::factory()->create([
            'installation_id' => $installation->id,
            'feature_id' => $implementing->id,
            'type' => 'Tasks',
        ]);

        FeatureLog::factory()->create([
            'installation_id' => $installation->id,
            'feature_id' => $implementing->id,
            'type' => 'Start',
            'status' => 'Implementation',
            'content' => 'Implementation started.',
        ]);

        FeatureLog::factory()->blockLog()->create([
            'installation_id' => $installation->id,
            'feature_id' => $blocked->id,
        ]);

        Directive::factory()->create([
            'installation_id' => $installation->id,
            'issued_by_user_id' => $user->id,
            'feature_id' => $implementing->id,
            'type' => 'RunFeature',
            'status' => 'Completed',
            'instructions' => null,
            'completed_at' => now()->subHour(),
        ]);
    }
}
