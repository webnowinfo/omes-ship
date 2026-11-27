<?php

namespace App\Shipbuilding\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Shipbuilding\Http\Requests\ShipSystemRequest;
use App\Shipbuilding\Http\Requests\ZoneRequest;
use App\Shipbuilding\Models\Cable;
use App\Shipbuilding\Models\Equipment;
use App\Shipbuilding\Models\HullUnit;
use App\Shipbuilding\Models\PipeSpool;
use App\Shipbuilding\Models\Project;
use App\Shipbuilding\Models\ShipSystem;
use App\Shipbuilding\Models\WorkPackage;
use App\Shipbuilding\Models\Zone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The two outfitting breakdowns of a project: zones (where) and systems
 * (what). Both are trees of a few hundred nodes at most, sent whole and
 * drawn indented.
 */
class OutfittingTreeController extends Controller
{
    public function zones(Project $project): Response
    {
        $zones = Zone::with('hullUnits:id,code')->where('project_id', $project->id)->get();
        $equipment = Equipment::where('project_id', $project->id)->whereNotNull('zone_id')->selectRaw('zone_id, COUNT(*) AS n')->groupBy('zone_id')->pluck('n', 'zone_id');

        return Inertia::render('shipbuilding/projects/Zones', [
            'project' => ProjectController::header($project),
            'rows' => self::flatten($zones, fn (Zone $z) => [
                ...$z->only(['id', 'parent_id', 'code', 'name', 'kind', 'deck', 'frame_from', 'frame_to']),
                'hull_unit_ids' => $z->hullUnits->pluck('id'),
                'hull_units' => $z->hullUnits->pluck('code')->sort(SORT_NATURAL)->values(),
                'equipment' => (int) ($equipment[$z->id] ?? 0),
            ]),
            'kinds' => Zone::KINDS,
            'units' => HullUnit::where('project_id', $project->id)->orderBy('code')->get(['id', 'code', 'name']),
        ]);
    }

    public function storeZone(ZoneRequest $request, Project $project): RedirectResponse
    {
        DB::transaction(function () use ($request, $project) {
            $zone = Zone::create([...$request->safe()->except('hull_unit_ids'), 'project_id' => $project->id]);
            $zone->hullUnits()->sync($request->validated('hull_unit_ids') ?? []);
        });

        return back()->with('success', __('Zone :code saved.', ['code' => $request->validated('code')]));
    }

    public function updateZone(ZoneRequest $request, Zone $zone): RedirectResponse
    {
        DB::transaction(function () use ($request, $zone) {
            $zone->update($request->safe()->except('hull_unit_ids'));
            $zone->hullUnits()->sync($request->validated('hull_unit_ids') ?? []);
        });

        return back()->with('success', __('Zone :code updated.', ['code' => $zone->code]));
    }

    public function destroyZone(Zone $zone): RedirectResponse
    {
        $zone->delete();

        return back()->with('success', __('Zone :code deleted with the zones inside it.', ['code' => $zone->code]));
    }

    public function systems(Project $project): Response
    {
        $systems = ShipSystem::where('project_id', $project->id)->get();
        $equipment = Equipment::where('project_id', $project->id)->whereNotNull('system_id')
            ->selectRaw('system_id, COUNT(*) AS n, SUM(CASE WHEN status IN (\'installed\', \'aligned\', \'connected\', \'commissioned\') THEN 1 ELSE 0 END) AS installed')
            ->groupBy('system_id')->get()->keyBy('system_id');

        return Inertia::render('shipbuilding/projects/Systems', [
            'project' => ProjectController::header($project),
            'rows' => self::flatten($systems, fn (ShipSystem $s) => [
                ...$s->only(['id', 'parent_id', 'code', 'name', 'discipline', 'commissioning_order']),
                'equipment' => (int) ($equipment[$s->id]->n ?? 0),
                'equipment_installed' => (int) ($equipment[$s->id]->installed ?? 0),
            ], fn ($a, $b) => strnatcmp($a->code, $b->code)),
            'disciplines' => WorkPackage::DISCIPLINES,
        ]);
    }

    /** One system and its subsystems: what belongs to it and how far each piece is (completion overview, §6.3). */
    public function showSystem(ShipSystem $system): Response
    {
        $ids = $system->subtreeIds();

        return Inertia::render('shipbuilding/systems/Show', [
            'project' => ProjectController::header(Project::findOrFail($system->project_id)),
            'system' => [...$system->only(['id', 'code', 'name', 'discipline', 'commissioning_order']), 'parent' => $system->parent?->only(['id', 'code', 'name'])],
            'subsystems' => ShipSystem::where('parent_id', $system->id)->orderBy('code')->get(['id', 'code', 'name']),
            'equipment' => Equipment::with('zone:id,code')->whereIn('system_id', $ids)->orderBy('tag_no')->get()
                ->map(fn (Equipment $e) => [...$e->only(['id', 'tag_no', 'name', 'status', 'serial_no']), 'zone' => $e->zone?->code, 'preservation_overdue' => $e->preservationOverdue()]),
            'statuses' => Equipment::STATUSES,
            ...self::systemExtras($system, $ids),
        ]);
    }

    /** Further sections of the system page (spools and cables, Phase 4b). */
    protected static function systemExtras(ShipSystem $system, array $ids): array
    {
        return [
            'spools' => PipeSpool::with('zone:id,code')->whereIn('system_id', $ids)->orderBy('spool_no')->get()
                ->map(fn (PipeSpool $s) => [...$s->only(['id', 'spool_no', 'nominal_diameter', 'line_class', 'status']), 'zone' => $s->zone?->code])->values(),
            'cables' => Cable::with(['fromEquipment:id,tag_no', 'toEquipment:id,tag_no'])->whereIn('system_id', $ids)->orderBy('cable_no')->get()
                ->map(fn (Cable $c) => [...$c->only(['id', 'cable_no', 'cable_type', 'status', 'design_length_m', 'pulled_length_m']), 'from' => $c->fromLabel(), 'to' => $c->toLabel()])->values(),
            'spoolStatuses' => PipeSpool::STATUSES,
            'cableStatuses' => Cable::STATUSES,
        ];
    }

    public function storeSystem(ShipSystemRequest $request, Project $project): RedirectResponse
    {
        ShipSystem::create([...$request->validated(), 'project_id' => $project->id]);

        return back()->with('success', __('System :code saved.', ['code' => $request->validated('code')]));
    }

    public function updateSystem(ShipSystemRequest $request, ShipSystem $system): RedirectResponse
    {
        $system->update($request->validated());

        return back()->with('success', __('System :code updated.', ['code' => $system->code]));
    }

    public function destroySystem(ShipSystem $system): RedirectResponse
    {
        $system->delete();

        return back()->with('success', __('System :code deleted with its subsystems.', ['code' => $system->code]));
    }

    /**
     * The tree as a flat list in display order (depth-first), each row with
     * its depth.
     *
     * @param  Collection<int, \Illuminate\Database\Eloquent\Model>  $nodes
     */
    public static function flatten(Collection $nodes, callable $row, ?callable $order = null): array
    {
        $order ??= fn ($a, $b) => strnatcmp($a->code, $b->code);
        $byParent = $nodes->groupBy(fn ($n) => (int) $n->parent_id);
        $ids = $nodes->pluck('id')->flip();
        $out = [];
        $walk = function (int $parent, int $depth) use (&$walk, &$out, $byParent, $row, $order) {
            foreach (($byParent[$parent] ?? collect())->sort($order) as $node) {
                $out[] = [...$row($node), 'depth' => $depth];
                $walk($node->id, $depth + 1);
            }
        };
        // Roots, and nodes whose parent is gone, start at depth 0.
        foreach ($byParent->keys()->filter(fn ($p) => $p === 0 || ! isset($ids[$p])) as $root) {
            $walk($root, 0);
        }

        return $out;
    }
}
