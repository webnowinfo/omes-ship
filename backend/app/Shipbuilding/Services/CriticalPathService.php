<?php

namespace App\Shipbuilding\Services;

use App\Shipbuilding\Models\Project;
use App\Shipbuilding\Models\WorkPackage;
use App\Shipbuilding\Models\WpDependency;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Critical path over a project's work packages, in calendar days.
 *
 * Durations come from each package's planned dates (whole days, inclusive).
 * Forward pass: a package with no predecessors starts on its own planned
 * start; every other package as early as its links allow —
 *   FS: ES ≥ EF(pred) + lag      SS: ES ≥ ES(pred) + lag
 *   FF: EF ≥ EF(pred) + lag      SF: EF ≥ ES(pred) + lag
 * Backward pass from the latest early finish gives late dates; total float is
 * LS − ES, and packages with no float are critical.
 *
 * `conflict_days` > 0 means the package is planned to start earlier than its
 * predecessors allow — the plan contradicts its own logic, and the Gantt says so.
 * Packages without planned dates are left out and listed as `unscheduled`.
 */
class CriticalPathService
{
    /**
     * @return array{packages: array<int, array{es: string, ef: string, ls: string, lf: string, float_days: int, critical: bool, conflict_days: int}>, finish: ?string, unscheduled: list<int>, cyclic: bool}
     */
    public function analyse(Project $project): array
    {
        $packages = WorkPackage::with('workOrder:id,planned_start_at,planned_end_at')
            ->where('project_id', $project->id)
            ->get()
            ->keyBy('id');

        $scheduled = $packages->filter(fn (WorkPackage $p) => $p->workOrder?->planned_start_at && $p->workOrder?->planned_end_at);
        $unscheduled = $packages->keys()->diff($scheduled->keys())->values()->all();

        if ($scheduled->isEmpty()) {
            return ['packages' => [], 'finish' => null, 'unscheduled' => $unscheduled, 'cyclic' => false];
        }

        $origin = CarbonImmutable::parse($scheduled->min(fn ($p) => $p->workOrder->planned_start_at))->startOfDay();
        $offset = fn ($date) => (int) $origin->diffInDays(CarbonImmutable::parse($date)->startOfDay(), false);

        $start = [];
        $duration = [];
        foreach ($scheduled as $id => $p) {
            $start[$id] = $offset($p->workOrder->planned_start_at);
            $duration[$id] = max(1, $offset($p->workOrder->planned_end_at) - $start[$id] + 1);
        }

        $links = WpDependency::whereIn('successor_id', $scheduled->keys())
            ->whereIn('predecessor_id', $scheduled->keys())
            ->get(['predecessor_id', 'successor_id', 'type', 'lag_days']);

        $order = $this->topologicalOrder($scheduled->keys(), $links);
        if ($order === null) {
            return ['packages' => [], 'finish' => null, 'unscheduled' => $unscheduled, 'cyclic' => true];
        }

        $incoming = $links->groupBy('successor_id');
        $outgoing = $links->groupBy('predecessor_id');

        // Forward pass.
        $es = [];
        $ef = [];
        foreach ($order as $id) {
            $preds = $incoming->get($id, collect());
            if ($preds->isEmpty()) {
                $es[$id] = $start[$id];
            } else {
                $es[$id] = $preds->map(function (WpDependency $l) use ($es, $ef, $duration, $id) {
                    $lag = (int) round((float) $l->lag_days);

                    return match ($l->type) {
                        'SS' => $es[$l->predecessor_id] + $lag,
                        'FF' => $ef[$l->predecessor_id] + $lag - $duration[$id],
                        'SF' => $es[$l->predecessor_id] + $lag - $duration[$id],
                        default => $ef[$l->predecessor_id] + $lag,
                    };
                })->max();
            }
            $ef[$id] = $es[$id] + $duration[$id];
        }

        // Backward pass.
        $finish = max($ef);
        $ls = [];
        $lf = [];
        foreach (array_reverse($order) as $id) {
            $succs = $outgoing->get($id, collect());
            $lf[$id] = $succs->isEmpty() ? $finish : $succs->map(function (WpDependency $l) use ($ls, $lf, $duration, $id) {
                $lag = (int) round((float) $l->lag_days);

                return match ($l->type) {
                    'SS' => $ls[$l->successor_id] - $lag + $duration[$id],
                    'FF' => $lf[$l->successor_id] - $lag,
                    'SF' => $lf[$l->successor_id] - $lag + $duration[$id],
                    default => $ls[$l->successor_id] - $lag,
                };
            })->min();
            $ls[$id] = $lf[$id] - $duration[$id];
        }

        $date = fn (int $day) => $origin->addDays($day)->toDateString();
        $result = [];
        foreach ($order as $id) {
            $float = $ls[$id] - $es[$id];
            $result[$id] = [
                'es' => $date($es[$id]),
                'ef' => $date($ef[$id] - 1), // inclusive last day
                'ls' => $date($ls[$id]),
                'lf' => $date($lf[$id] - 1),
                'float_days' => $float,
                'critical' => $float <= 0,
                'conflict_days' => max(0, $es[$id] - $start[$id]),
            ];
        }

        return ['packages' => $result, 'finish' => $date($finish - 1), 'unscheduled' => $unscheduled, 'cyclic' => false];
    }

    /**
     * Kahn's algorithm. Null when the links contain a cycle (saving refuses one,
     * so this only guards against data edited outside the application).
     *
     * @return list<int>|null
     */
    private function topologicalOrder(Collection $ids, Collection $links): ?array
    {
        $indegree = $ids->mapWithKeys(fn ($id) => [$id => 0])->all();
        foreach ($links as $l) {
            $indegree[$l->successor_id]++;
        }

        $queue = array_keys(array_filter($indegree, fn ($n) => $n === 0));
        sort($queue);
        $order = [];
        $outgoing = $links->groupBy('predecessor_id');

        while ($queue) {
            $id = array_shift($queue);
            $order[] = $id;
            foreach ($outgoing->get($id, collect()) as $l) {
                if (--$indegree[$l->successor_id] === 0) {
                    $queue[] = $l->successor_id;
                }
            }
        }

        return count($order) === count($indegree) ? $order : null;
    }
}
