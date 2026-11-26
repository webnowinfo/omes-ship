<?php

namespace App\Shipbuilding\Services;

use App\Models\BatchStep;
use App\Models\EmployeeActivity;
use App\Models\WorkOrder;
use App\Shipbuilding\Models\ProgressSnapshot;
use App\Shipbuilding\Models\Project;
use App\Shipbuilding\Models\WorkPackage;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Earned-value progress of a project (docs/shipbuilding §3.3), in man-hours.
 *
 *   progress  per package, by its method:
 *               manual    — as entered
 *               quantity  — done ÷ planned quantity
 *               steps     — estimated minutes of finished (done or skipped)
 *                           steps ÷ all steps of the order; by count when
 *                           no step has an estimate
 *               milestone — 0 / 50 / 100: not started, started, done
 *   EV  earned  = budget × progress
 *   PV  planned = budget spread evenly over the planned dates, up to a date
 *   AC  actual  = hours booked on the package's work order up to a date
 *   SPI = EV ÷ PV (below 1: behind schedule)    CPI = EV ÷ AC (below 1: over budget)
 *
 * Weekly snapshots keep the history: a budget revised later does not rewrite
 * last month's curve.
 */
class ProgressService
{
    private const STARTED = [WorkOrder::STATUS_IN_PROGRESS, WorkOrder::STATUS_BLOCKED, WorkOrder::STATUS_PAUSED, WorkOrder::STATUS_CHANGE_HOLD];

    public function progressOf(WorkPackage $package): float
    {
        return round(match ($package->progress_method) {
            'quantity' => (float) $package->planned_quantity > 0
                ? min(100, 100 * (float) $package->done_quantity / (float) $package->planned_quantity)
                : 0,
            'milestone' => match (true) {
                $package->workOrder?->status === WorkOrder::STATUS_DONE => 100,
                in_array($package->workOrder?->status, self::STARTED, true) => 50,
                default => 0,
            },
            'steps' => $this->stepsProgress($package),
            default => (float) $package->progress_pct,
        }, 2);
    }

    /** Store the derived progress of every steps- and milestone-measured package. */
    public function refresh(Project $project): void
    {
        WorkPackage::with('workOrder:id,status')
            ->where('project_id', $project->id)
            ->whereIn('progress_method', ['steps', 'milestone'])
            ->get()
            ->each(function (WorkPackage $p) {
                $pct = $this->progressOf($p);
                if (abs($pct - (float) $p->progress_pct) > 0.001) {
                    $p->update(['progress_pct' => $pct]);
                }
            });
    }

    /**
     * Budget, PV, EV and AC of the project at a moment, with SPI, CPI and
     * percent complete.
     *
     * @return array{budget: float, pv: float, ev: float, ac: float, spi: ?float, cpi: ?float, percent: float}
     */
    public function figures(Project $project, ?CarbonInterface $at = null): array
    {
        $at = CarbonImmutable::instance($at ?? now());
        $packages = $this->packages($project);
        $actual = $this->actualHours($packages->pluck('work_order_id')->all(), $at);

        $budget = (float) $packages->sum('budget_hours');
        $pv = (float) $packages->sum(fn (WorkPackage $p) => $this->plannedAt($p, $at));
        $ev = (float) $packages->sum(fn (WorkPackage $p) => (float) $p->budget_hours * $this->progressOf($p) / 100);
        $ac = (float) array_sum($actual);

        return [
            'budget' => round($budget, 1),
            'pv' => round($pv, 1),
            'ev' => round($ev, 1),
            'ac' => round($ac, 1),
            'spi' => $pv > 0 ? round($ev / $pv, 2) : null,
            'cpi' => $ac > 0 ? round($ev / $ac, 2) : null,
            'percent' => $budget > 0 ? round(100 * $ev / $budget, 1) : 0.0,
        ];
    }

    /** Record (or overwrite) this week's snapshot. */
    public function snapshot(Project $project, ?CarbonInterface $now = null): ProgressSnapshot
    {
        $now = CarbonImmutable::instance($now ?? now());
        $this->refresh($project);
        $f = $this->figures($project, $now);

        return ProgressSnapshot::updateOrCreate(
            ['project_id' => $project->id, 'week_start' => $now->startOfWeek(CarbonInterface::MONDAY)->toDateString()],
            ['budget_hours' => $f['budget'], 'planned_hours' => $f['pv'], 'earned_hours' => $f['ev'], 'actual_hours' => $f['ac']],
        );
    }

    /**
     * The S-curve, one point per week: PV from the current plan for every week
     * of the project; EV and AC from the snapshots for past weeks and live for
     * the current one; nothing for weeks still ahead.
     *
     * @return list<array{week: string, pv: float, ev: ?float, ac: ?float}>
     */
    public function curve(Project $project, ?CarbonInterface $now = null): array
    {
        $now = CarbonImmutable::instance($now ?? now());
        $packages = $this->packages($project);
        $starts = $packages->map(fn ($p) => $p->workOrder?->planned_start_at)->filter();
        $ends = $packages->map(fn ($p) => $p->workOrder?->planned_end_at)->filter();

        $first = CarbonImmutable::parse(collect([$project->planned_start_date, $starts->min()])->filter()->min())->startOfWeek(CarbonInterface::MONDAY);
        $last = CarbonImmutable::parse(collect([$project->planned_end_date, $ends->max(), $now])->filter()->max())->startOfWeek(CarbonInterface::MONDAY);

        $snapshots = ProgressSnapshot::where('project_id', $project->id)->get()->keyBy(fn ($s) => $s->week_start->toDateString());
        $thisWeek = $now->startOfWeek(CarbonInterface::MONDAY)->toDateString();
        $live = $this->figures($project, $now);

        $points = [];
        for ($week = $first; $week <= $last && count($points) < 520; $week = $week->addWeek()) {
            $key = $week->toDateString();
            $endOfWeek = $week->addDays(6)->endOfDay();
            $snap = $snapshots->get($key);

            $points[] = [
                'week' => $key,
                'pv' => round((float) $packages->sum(fn ($p) => $this->plannedAt($p, $endOfWeek)), 1),
                'ev' => $key === $thisWeek ? $live['ev'] : ($snap ? (float) $snap->earned_hours : null),
                'ac' => $key === $thisWeek ? $live['ac'] : ($snap ? (float) $snap->actual_hours : null),
            ];
        }

        return $points;
    }

    /**
     * Budget, earned and actual hours per stage.
     *
     * @return list<array{stage: string, budget: float, earned: float, actual: float}>
     */
    public function byStage(Project $project): array
    {
        $packages = $this->packages($project);
        $actual = $this->actualHours($packages->pluck('work_order_id')->all(), now());

        return $packages->groupBy('stage')->map(fn (Collection $group, string $stage) => [
            'stage' => $stage,
            'budget' => round((float) $group->sum('budget_hours'), 1),
            'earned' => round((float) $group->sum(fn ($p) => (float) $p->budget_hours * $this->progressOf($p) / 100), 1),
            'actual' => round((float) $group->sum(fn ($p) => $actual[$p->work_order_id] ?? 0), 1),
        ])->sortBy(fn ($row) => array_search($row['stage'], WorkPackage::STAGES, true))->values()->all();
    }

    /** Budget spread evenly over the planned dates, up to `$at`. */
    public function plannedAt(WorkPackage $package, CarbonInterface $at): float
    {
        $start = $package->workOrder?->planned_start_at;
        $end = $package->workOrder?->planned_end_at;
        if (! $start || ! $end) {
            return 0;
        }
        if ($at <= $start) {
            return 0;
        }
        if ($at >= $end) {
            return (float) $package->budget_hours;
        }

        $span = max(1, $start->diffInSeconds($end));

        return (float) $package->budget_hours * $start->diffInSeconds($at) / $span;
    }

    /** @return Collection<int, WorkPackage> */
    private function packages(Project $project): Collection
    {
        return WorkPackage::with('workOrder:id,status,planned_start_at,planned_end_at')
            ->where('project_id', $project->id)
            ->get();
    }

    private function stepsProgress(WorkPackage $package): float
    {
        $steps = BatchStep::whereHas('batch', fn ($q) => $q->where('work_order_id', $package->work_order_id))
            ->get(['status', 'estimated_duration_minutes']);

        if ($steps->isEmpty()) {
            return $package->workOrder?->status === WorkOrder::STATUS_DONE ? 100 : 0;
        }

        $weighted = $steps->contains(fn ($s) => (int) $s->estimated_duration_minutes > 0);
        $weight = fn ($s) => $weighted ? max(0, (int) $s->estimated_duration_minutes) : 1;
        $total = $steps->sum($weight);
        $finished = $steps->whereIn('status', [BatchStep::STATUS_DONE, BatchStep::STATUS_SKIPPED])->sum($weight);

        return $total > 0 ? 100 * $finished / $total : 0;
    }

    /**
     * Hours booked per work order up to a moment.
     *
     * @param  list<int>  $workOrderIds
     * @return array<int, float>
     */
    private function actualHours(array $workOrderIds, CarbonInterface $at): array
    {
        return EmployeeActivity::whereIn('work_order_id', $workOrderIds)
            ->whereNotNull('ends_at')
            ->where('ends_at', '<=', $at)
            ->get(['work_order_id', 'starts_at', 'ends_at'])
            ->groupBy('work_order_id')
            ->map(fn ($acts) => $acts->sum(fn ($a) => max(0, $a->starts_at->diffInMinutes($a->ends_at)) / 60))
            ->all();
    }
}
