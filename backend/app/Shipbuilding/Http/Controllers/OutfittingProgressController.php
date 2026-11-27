<?php

namespace App\Shipbuilding\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Shipbuilding\Models\Cable;
use App\Shipbuilding\Models\Equipment;
use App\Shipbuilding\Models\HullUnit;
use App\Shipbuilding\Models\PipeSpool;
use App\Shipbuilding\Models\Project;
use App\Shipbuilding\Models\ShipSystem;
use App\Shipbuilding\Models\WorkPackage;
use App\Shipbuilding\Models\Zone;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Outfitting progress of a project (docs/shipbuilding §6.4): spools installed
 * and cable metres pulled per week, per zone and per system; the
 * pre-outfitting ratio; equipment overdue for preservation; and the work
 * packages fed from these records.
 *
 * Pre-outfitting ratio: of the spools and equipment installed in a hull unit
 * (hull unit set), the share installed before that unit was erected — or
 * while it is still not erected. Work done in the block is cheaper than on
 * board.
 */
class OutfittingProgressController extends Controller
{
    private const WEEKS = 12;

    public function index(Project $project): Response
    {
        $spools = PipeSpool::where('project_id', $project->id)->get(['id', 'status', 'zone_id', 'system_id', 'hull_unit_id', 'installed_at']);
        $cables = Cable::where('project_id', $project->id)->get(['id', 'status', 'system_id', 'route', 'design_length_m', 'pulled_length_m', 'pulled_at', 'from_terminated_at', 'to_terminated_at']);
        $equipment = Equipment::where('project_id', $project->id)->get(['id', 'status', 'zone_id', 'system_id', 'hull_unit_id', 'installed_at', 'preservation_interval_days', 'last_preserved_at']);
        $zones = Zone::where('project_id', $project->id)->get(['id', 'parent_id', 'code', 'name']);
        $systems = ShipSystem::where('project_id', $project->id)->get(['id', 'parent_id', 'code', 'name']);

        return Inertia::render('shipbuilding/projects/Outfitting', [
            'project' => ProjectController::header($project),
            'kpis' => [
                'spools_installed' => $spools->filter(fn ($s) => $s->atLeast('installed'))->count(),
                'spools_total' => $spools->count(),
                'cable_pulled_m' => round((float) $cables->filter(fn ($c) => $c->atLeast('pulled'))->sum('pulled_length_m'), 1),
                'cable_design_m' => round((float) $cables->sum('design_length_m'), 1),
                'equipment_installed' => $equipment->filter(fn ($e) => $e->isInstalled())->count(),
                'equipment_total' => $equipment->count(),
                'preservation_overdue' => $equipment->filter(fn ($e) => $e->preservationOverdue())->count(),
                ...$this->preOutfitting($project, $spools, $equipment),
            ],
            'weeks' => $this->weeks($spools, $cables),
            'byZone' => OutfittingTreeController::flatten($zones, fn (Zone $z) => ['id' => $z->id, 'code' => $z->code, 'name' => $z->name]
                + $this->scope(self::subtree($z->id, $zones), $zones, $spools, $cables, $equipment, 'zone')),
            'bySystem' => OutfittingTreeController::flatten($systems, fn (ShipSystem $s) => ['id' => $s->id, 'code' => $s->code, 'name' => $s->name]
                + $this->scope(self::subtree($s->id, $systems), $zones, $spools, $cables, $equipment, 'system')),
            'packages' => WorkPackage::with(['workOrder:id,order_no,description', 'project:id'])
                ->where('project_id', $project->id)->whereNotNull('quantity_source')->where('progress_method', 'quantity')->get()
                ->map(fn (WorkPackage $p) => [
                    'id' => $p->id, 'order_no' => $p->workOrder?->order_no, 'description' => $p->workOrder?->description,
                    'source' => $p->quantity_source, 'zone' => $zones->firstWhere('id', $p->zone_id)?->code, 'system' => $systems->firstWhere('id', $p->system_id)?->code,
                    'unit' => $p->quantity_unit, 'done' => (float) $p->done_quantity, 'planned' => (float) $p->planned_quantity, 'progress_pct' => (float) $p->progress_pct,
                ])->sortBy('order_no', SORT_NATURAL)->values(),
        ]);
    }

    /** @return list<int> */
    public static function subtree(int $id, Collection $nodes): array
    {
        $byParent = $nodes->groupBy(fn ($n) => (int) $n->parent_id);
        $ids = [$id];
        for ($i = 0; $i < count($ids); $i++) {
            foreach ($byParent[$ids[$i]] ?? [] as $child) {
                $ids[] = $child->id;
            }
        }

        return $ids;
    }

    /** Spools, cable metres and equipment within a zone or system subtree. */
    private function scope(array $ids, Collection $zones, Collection $spools, Collection $cables, Collection $equipment, string $by): array
    {
        $column = $by === 'zone' ? 'zone_id' : 'system_id';
        $s = $spools->whereIn($column, $ids);
        $e = $equipment->whereIn($column, $ids);
        if ($by === 'zone') {
            $codes = $zones->whereIn('id', $ids)->pluck('code')->all();
            $c = $cables->filter(fn (Cable $x) => array_intersect($x->route ?? [], $codes) !== []);
        } else {
            $c = $cables->whereIn('system_id', $ids);
        }

        return [
            'spools_installed' => $s->filter(fn ($x) => $x->atLeast('installed'))->count(), 'spools_total' => $s->count(),
            'cable_pulled_m' => round((float) $c->filter(fn ($x) => $x->atLeast('pulled'))->sum('pulled_length_m'), 1), 'cable_design_m' => round((float) $c->sum('design_length_m'), 1),
            'cable_ends' => $c->sum(fn ($x) => $x->endsTerminated()), 'cable_ends_total' => 2 * $c->count(),
            'equipment_installed' => $e->filter(fn ($x) => $x->isInstalled())->count(), 'equipment_total' => $e->count(),
        ];
    }

    /** @return array{pre_outfitted: int, installed_in_units: int, pre_outfitting_pct: ?float} */
    private function preOutfitting(Project $project, Collection $spools, Collection $equipment): array
    {
        $erected = HullUnit::where('project_id', $project->id)->pluck('erected_at', 'id');
        $items = $spools->filter(fn ($s) => $s->atLeast('installed'))->concat($equipment->filter(fn ($e) => $e->isInstalled()))
            ->filter(fn ($x) => $x->hull_unit_id && $x->installed_at);
        $pre = $items->filter(function ($x) use ($erected) {
            $at = $erected[$x->hull_unit_id] ?? null;

            return $at === null || $x->installed_at->lt($at);
        })->count();

        return [
            'pre_outfitted' => $pre,
            'installed_in_units' => $items->count(),
            'pre_outfitting_pct' => $items->isEmpty() ? null : round(100 * $pre / $items->count(), 1),
        ];
    }

    /** Spools installed and cable metres pulled per week, the last twelve weeks. */
    private function weeks(Collection $spools, Collection $cables): array
    {
        $first = CarbonImmutable::now()->startOfWeek(CarbonInterface::MONDAY)->subWeeks(self::WEEKS - 1);
        $weeks = [];
        for ($i = 0; $i < self::WEEKS; $i++) {
            $weeks[$first->addWeeks($i)->toDateString()] = ['week' => $first->addWeeks($i)->toDateString(), 'spools' => 0, 'metres' => 0.0];
        }
        $key = fn (?CarbonInterface $at) => $at ? CarbonImmutable::instance($at)->startOfWeek(CarbonInterface::MONDAY)->toDateString() : null;
        foreach ($spools as $s) {
            if ($s->atLeast('installed') && isset($weeks[$k = $key($s->installed_at)])) {
                $weeks[$k]['spools']++;
            }
        }
        foreach ($cables as $c) {
            if ($c->atLeast('pulled') && isset($weeks[$k = $key($c->pulled_at)])) {
                $weeks[$k]['metres'] = round($weeks[$k]['metres'] + (float) $c->pulled_length_m, 1);
            }
        }

        return array_values($weeks);
    }
}
