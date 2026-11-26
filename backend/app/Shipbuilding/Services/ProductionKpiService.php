<?php

namespace App\Shipbuilding\Services;

use App\Models\WorkOrder;
use App\Shipbuilding\Models\HullUnit;
use App\Shipbuilding\Models\Nest;
use App\Shipbuilding\Models\Part;
use App\Shipbuilding\Models\Project;
use App\Shipbuilding\Models\Remnant;
use App\Shipbuilding\Models\WorkPackage;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * The hull-production figures of a project (docs/shipbuilding §4.7):
 *
 *  - steel tonnes cut and erected per week: parts by `cut_at` (net weight ×
 *    quantity), erection units by `erected_at` (net weight; the blocks inside
 *    a ring section are not counted again);
 *  - man-hours per tonne, by stage and by erection unit: hours booked on the
 *    packages over the steel weight they carry (stage) or the unit's net
 *    weight (unit, all packages of its subtree);
 *  - nest utilisation (cut nests, weighted by plate area) and remnant reuse
 *    (area of the project's offcuts nested again over all registered);
 *  - units behind plan: a linked package whose planned end has passed while
 *    the package is not finished.
 */
class ProductionKpiService
{
    public function __construct(private ProgressService $progress) {}

    public function forProject(Project $project, ?CarbonInterface $now = null, int $weeks = 12): array
    {
        $now = CarbonImmutable::instance($now ?? now());

        return [
            'totals' => $this->totals($project),
            'weeks' => $this->weekly($project, $now, $weeks),
            'by_stage' => $this->hoursPerTonneByStage($project, $now),
            'by_unit' => $this->hoursPerTonneByUnit($project, $now),
            'nesting' => $this->nesting($project),
            'behind' => $this->behindPlan($project, $now),
        ];
    }

    private function totals(Project $project): array
    {
        $parts = Part::where('project_id', $project->id);
        $total = (clone $parts)->get(['net_weight_kg', 'quantity', 'status']);
        $weight = fn (Collection $p) => round($p->sum(fn ($x) => (float) $x->net_weight_kg * $x->quantity) / 1000, 1);
        $erection = $this->erectionUnits($project);
        $hull = HullUnit::where('project_id', $project->id)->whereNull('parent_id')->sum('net_weight_t');

        return [
            'parts_t' => $weight($total),
            'cut_t' => $weight($total->whereIn('status', ['cut', 'formed', 'fitted'])),
            'fitted_t' => $weight($total->where('status', 'fitted')),
            'hull_t' => round((float) $hull, 1),
            'erected_t' => round((float) $erection->where('status', 'erected')->sum('net_weight_t'), 1),
            'erection_units' => $erection->count(),
            'erected_units' => $erection->where('status', 'erected')->count(),
        ];
    }

    /** @return list<array{week: string, cut_t: float, erected_t: float}> */
    private function weekly(Project $project, CarbonImmutable $now, int $weeks): array
    {
        $first = $now->startOfWeek()->subWeeks($weeks - 1);
        $rows = [];
        for ($i = 0; $i < $weeks; $i++) {
            $rows[$first->addWeeks($i)->toDateString()] = ['week' => $first->addWeeks($i)->toDateString(), 'cut_t' => 0.0, 'erected_t' => 0.0];
        }
        $weekOf = fn (CarbonInterface $at) => CarbonImmutable::instance($at)->startOfWeek()->toDateString();

        foreach (Part::where('project_id', $project->id)->whereNotNull('cut_at')->where('cut_at', '>=', $first)->get(['cut_at', 'net_weight_kg', 'quantity']) as $part) {
            if (isset($rows[$key = $weekOf($part->cut_at)])) {
                $rows[$key]['cut_t'] += (float) $part->net_weight_kg * $part->quantity / 1000;
            }
        }
        foreach ($this->erectionUnits($project)->whereNotNull('erected_at') as $unit) {
            if (isset($rows[$key = $weekOf($unit->erected_at)])) {
                $rows[$key]['erected_t'] += (float) $unit->net_weight_t;
            }
        }

        return array_values(array_map(fn ($r) => [...$r, 'cut_t' => round($r['cut_t'], 1), 'erected_t' => round($r['erected_t'], 1)], $rows));
    }

    private function hoursPerTonneByStage(Project $project, CarbonImmutable $now): array
    {
        $packages = WorkPackage::where('project_id', $project->id)->get(['id', 'work_order_id', 'stage', 'steel_weight_t']);
        $hours = $this->progress->actualHours($packages->pluck('work_order_id')->all(), $now);

        return $packages->groupBy('stage')->map(function (Collection $group, string $stage) use ($hours) {
            $booked = $group->sum(fn ($p) => $hours[$p->work_order_id] ?? 0);
            $tonnes = (float) $group->sum('steel_weight_t');

            return ['stage' => $stage, 'hours' => round($booked, 1), 'tonnes' => round($tonnes, 1), 'hours_per_t' => $tonnes > 0 ? round($booked / $tonnes, 1) : null];
        })->sortBy(fn ($row) => array_search($row['stage'], WorkPackage::STAGES, true))->values()->all();
    }

    private function hoursPerTonneByUnit(Project $project, CarbonImmutable $now): array
    {
        $packages = WorkPackage::with('hullUnit:id,path')->where('project_id', $project->id)->whereNotNull('hull_unit_id')->get(['id', 'work_order_id', 'hull_unit_id']);
        $hours = $this->progress->actualHours($packages->pluck('work_order_id')->all(), $now);

        return $this->erectionUnits($project)->map(function (HullUnit $unit) use ($packages, $hours) {
            $booked = $packages->filter(fn ($p) => str_starts_with((string) $p->hullUnit?->path, $unit->path))->sum(fn ($p) => $hours[$p->work_order_id] ?? 0);
            $tonnes = (float) $unit->net_weight_t;

            return ['id' => $unit->id, 'code' => $unit->code, 'name' => $unit->name, 'status' => $unit->status, 'hours' => round($booked, 1), 'tonnes' => round($tonnes, 1), 'hours_per_t' => $tonnes > 0 && $booked > 0 ? round($booked / $tonnes, 1) : null];
        })->values()->all();
    }

    private function nesting(Project $project): array
    {
        $nests = Nest::where('project_id', $project->id)->where('status', 'cut')->get(['id', 'plate_length_mm', 'plate_width_mm', 'utilisation_pct']);
        $withUtilisation = $nests->whereNotNull('utilisation_pct');
        $area = $withUtilisation->sum(fn ($n) => $n->plateAreaM2());

        $remnants = Remnant::whereIn('nest_id', Nest::where('project_id', $project->id)->select('id'))->get(['status', 'area_m2']);
        $registered = (float) $remnants->sum('area_m2');

        return [
            'cut_nests' => $nests->count(),
            'utilisation_pct' => $area > 0 ? round($withUtilisation->sum(fn ($n) => $n->plateAreaM2() * (float) $n->utilisation_pct) / $area, 1) : null,
            'remnants' => $remnants->count(),
            'remnants_used' => $remnants->where('status', 'used')->count(),
            'remnant_reuse_pct' => $registered > 0 ? round(100 * (float) $remnants->where('status', 'used')->sum('area_m2') / $registered, 1) : null,
        ];
    }

    private function behindPlan(Project $project, CarbonImmutable $now): array
    {
        $packages = WorkPackage::with(['workOrder:id,order_no,status,planned_end_at', 'hullUnit:id,code,name,status'])
            ->where('project_id', $project->id)->whereNotNull('hull_unit_id')->get();

        return $packages
            ->filter(fn (WorkPackage $p) => $p->workOrder?->planned_end_at !== null
                && $p->workOrder->planned_end_at < $now
                && ! in_array($p->workOrder->status, [WorkOrder::STATUS_DONE, WorkOrder::STATUS_CANCELLED], true)
                && $this->progress->progressOf($p) < 100)
            ->groupBy('hull_unit_id')
            ->map(function (Collection $late) use ($now) {
                $unit = $late->first()->hullUnit;
                $oldest = $late->min(fn ($p) => $p->workOrder->planned_end_at);

                return [
                    'id' => $unit?->id, 'code' => $unit?->code, 'name' => $unit?->name, 'status' => $unit?->status,
                    'packages' => $late->map(fn ($p) => ['id' => $p->id, 'order_no' => $p->workOrder->order_no, 'stage' => $p->stage])->values(),
                    'days_late' => (int) CarbonImmutable::instance($oldest)->startOfDay()->diffInDays($now->startOfDay()),
                ];
            })
            ->sortByDesc('days_late')->values()->all();
    }

    /** @return Collection<int, HullUnit> */
    private function erectionUnits(Project $project): Collection
    {
        return HullUnit::where('project_id', $project->id)
            ->whereHas('level', fn ($q) => $q->where('is_erection_unit', true))
            ->orderBy('code')->get(['id', 'code', 'name', 'path', 'status', 'net_weight_t', 'erected_at']);
    }
}
