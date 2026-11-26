<?php

namespace App\Shipbuilding\Console;

use App\Shipbuilding\Models\Project;
use App\Shipbuilding\Services\ProgressService;
use App\Shipbuilding\ShipbuildingServiceProvider;
use App\Support\ModuleRegistry;
use Illuminate\Console\Command;

/**
 * Record this week's progress (PV, EV, AC) for every open project — the
 * history behind the S-curve. Scheduled weekly; running it again in the same
 * week overwrites that week's snapshot.
 */
class SnapshotProgressCommand extends Command
{
    protected $signature = 'shipbuilding:snapshot-progress {--project= : Only this project code}';

    protected $description = 'Record this week\'s earned-value progress of open shipbuilding projects';

    public function handle(ProgressService $progress): int
    {
        if (! ModuleRegistry::isModuleEnabled(ShipbuildingServiceProvider::TAB)) {
            $this->info('The Shipbuilding module is off; nothing to record.');

            return self::SUCCESS;
        }

        $projects = Project::whereIn('status', ['planning', 'active', 'on_hold'])
            ->when($this->option('project'), fn ($q, $code) => $q->where('code', $code))
            ->get();

        foreach ($projects as $project) {
            $s = $progress->snapshot($project);
            $this->line(sprintf('%s  week %s  PV %.1f  EV %.1f  AC %.1f', $project->code, $s->week_start->toDateString(), $s->planned_hours, $s->earned_hours, $s->actual_hours));
        }

        $this->info(sprintf('%d project(s) recorded.', $projects->count()));

        return self::SUCCESS;
    }
}
