<?php

namespace App\Shipbuilding\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\ServerTableRequest;
use App\Models\Material;
use App\Shipbuilding\Http\Requests\PipeSpoolRequest;
use App\Shipbuilding\Models\HullUnit;
use App\Shipbuilding\Models\PipeSpool;
use App\Shipbuilding\Models\Project;
use App\Shipbuilding\Models\ShipSystem;
use App\Shipbuilding\Models\WeldJoint;
use App\Shipbuilding\Models\Zone;
use App\Shipbuilding\Services\SpoolService;
use App\Support\ServerTable\ServerTableQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** A project's pipe spools: isometric, where they go, their welds and how far along they are. */
class PipeSpoolController extends Controller
{
    public function __construct(private SpoolService $spools) {}

    public function index(Request $request, Project $project): Response
    {
        $system = $request->integer('system') ? ShipSystem::where('project_id', $project->id)->find($request->integer('system')) : null;
        $counts = PipeSpool::where('project_id', $project->id)->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status');
        $atLeast = fn (string $status) => (int) collect(array_slice(PipeSpool::STATUSES, array_search($status, PipeSpool::STATUSES, true)))->sum(fn ($s) => $counts[$s] ?? 0);

        return Inertia::render('shipbuilding/projects/Spools', [
            'project' => ProjectController::header($project),
            'systemFilter' => $system ? ['id' => $system->id, 'code' => $system->code, 'name' => $system->name] : null,
            'systems' => ShipSystem::where('project_id', $project->id)->orderBy('code')->get(['id', 'code', 'name']),
            'zones' => Zone::where('project_id', $project->id)->orderBy('code')->get(['id', 'code', 'name']),
            'units' => HullUnit::where('project_id', $project->id)->orderBy('code')->get(['id', 'code', 'name']),
            'materials' => Material::where('is_active', true)->orderBy('code')->get(['id', 'code', 'name']),
            'statuses' => PipeSpool::STATUSES,
            'summary' => [
                'total' => (int) $counts->sum(),
                'ndt_accepted' => $atLeast('ndt_accepted'),
                'delivered' => $atLeast('delivered'),
                'installed' => $atLeast('installed'),
            ],
        ]);
    }

    public function rows(ServerTableRequest $request, Project $project): JsonResponse
    {
        $query = PipeSpool::query()
            ->where('sb_pipe_spools.project_id', $project->id)
            ->leftJoin('sb_systems', 'sb_systems.id', '=', 'sb_pipe_spools.system_id')
            ->leftJoin('sb_zones', 'sb_zones.id', '=', 'sb_pipe_spools.zone_id')
            ->leftJoin('sb_hull_units', 'sb_hull_units.id', '=', 'sb_pipe_spools.hull_unit_id')
            ->select(['sb_pipe_spools.*', 'sb_systems.code as system_code', 'sb_zones.code as zone_code', 'sb_hull_units.code as unit_code'])
            ->selectSub(WeldJoint::query()->whereColumn('spool_id', 'sb_pipe_spools.id')->selectRaw('COUNT(*)'), 'joints_total')
            ->selectSub(WeldJoint::query()->whereColumn('spool_id', 'sb_pipe_spools.id')->where('status', 'accepted')->selectRaw('COUNT(*)'), 'joints_accepted');

        return ServerTableQuery::for($query)
            ->columns([
                'spool_no' => ['column' => 'sb_pipe_spools.spool_no'],
                'iso_drawing_no' => ['column' => 'sb_pipe_spools.iso_drawing_no'],
                'line_class' => ['column' => 'sb_pipe_spools.line_class'],
                'nominal_diameter' => ['column' => 'sb_pipe_spools.nominal_diameter'],
                'system_code' => ['column' => 'sb_systems.code'],
                'zone_code' => ['column' => 'sb_zones.code'],
                'unit_code' => ['column' => 'sb_hull_units.code'],
                'location' => ['column' => 'sb_pipe_spools.location'],
                'status' => ['type' => 'enum', 'column' => 'sb_pipe_spools.status'],
                'system' => ['sort' => false, 'search' => false, 'apply' => function ($q, $value) use ($project) {
                    $system = ShipSystem::where('project_id', $project->id)->find((int) (is_array($value) ? ($value['eq'] ?? 0) : $value));
                    $system ? $q->whereIn('sb_pipe_spools.system_id', $system->subtreeIds()) : $q->whereIn('sb_pipe_spools.id', []);
                }],
            ])
            ->defaultSort('spool_no')
            ->respond($request, fn (PipeSpool $s) => [
                ...$s->only(['id', 'spool_no', 'system_id', 'zone_id', 'hull_unit_id', 'iso_drawing_no', 'iso_revision', 'line_class', 'material_id',
                    'nominal_diameter', 'length_m', 'weight_kg', 'test_pressure_bar', 'coating_spec', 'status', 'location']),
                'system_code' => $s->system_code, 'zone_code' => $s->zone_code, 'unit_code' => $s->unit_code,
                'joints_total' => (int) $s->joints_total, 'joints_accepted' => (int) $s->joints_accepted,
                'pressure_tested_at' => $s->pressure_tested_at?->toDateString(),
                'installed_at' => $s->installed_at?->toDateString(),
                'next' => $this->spools->next($s),
            ]);
    }

    public function store(PipeSpoolRequest $request, Project $project): RedirectResponse
    {
        $spool = PipeSpool::create([...$request->validated(), 'project_id' => $project->id]);

        return back()->with('success', __('Spool :spool added.', ['spool' => $spool->spool_no]));
    }

    public function update(PipeSpoolRequest $request, PipeSpool $spool): RedirectResponse
    {
        $spool->update($request->validated());

        return back()->with('success', __('Spool :spool updated.', ['spool' => $spool->spool_no]));
    }

    public function destroy(PipeSpool $spool): RedirectResponse
    {
        $spool->delete();

        return back()->with('success', __('Spool :spool deleted with its weld joints.', ['spool' => $spool->spool_no]));
    }

    /** One status forward, with that step's check. */
    public function advance(Request $request, PipeSpool $spool): RedirectResponse
    {
        try {
            $this->spools->advance($spool, $request->user());
        } catch (ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first());
        }

        return back()->with('success', __('Spool :spool is now :status.', ['spool' => $spool->spool_no, 'status' => mb_strtolower(__(self::statusLabel($spool->status)))]));
    }

    public static function statusLabel(string $status): string
    {
        return [
            'planned' => 'Planned', 'fabricated' => 'Fabricated', 'welded' => 'Welded', 'ndt_accepted' => 'NDT accepted',
            'pressure_tested' => 'Pressure tested', 'coated' => 'Coated', 'delivered' => 'Delivered', 'installed' => 'Installed', 'system_tested' => 'System tested',
        ][$status] ?? $status;
    }
}
