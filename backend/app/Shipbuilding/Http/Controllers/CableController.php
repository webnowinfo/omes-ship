<?php

namespace App\Shipbuilding\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\ServerTableRequest;
use App\Models\Material;
use App\Shipbuilding\Http\Requests\CableRequest;
use App\Shipbuilding\Http\Requests\CableStepRequest;
use App\Shipbuilding\Models\Cable;
use App\Shipbuilding\Models\Equipment;
use App\Shipbuilding\Models\Project;
use App\Shipbuilding\Models\ShipSystem;
use App\Shipbuilding\Models\Zone;
use App\Shipbuilding\Services\CableService;
use App\Support\ServerTable\ServerTableQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** The cable schedule of a project, and the pulling list of a zone. */
class CableController extends Controller
{
    public function __construct(private CableService $cables) {}

    public function index(Project $project): Response
    {
        $all = Cable::where('project_id', $project->id)->get(['id', 'status', 'design_length_m', 'pulled_length_m', 'from_terminated_at', 'to_terminated_at']);

        return Inertia::render('shipbuilding/projects/Cables', [
            'project' => ProjectController::header($project),
            ...self::options($project),
            'statuses' => Cable::STATUSES,
            'summary' => [
                'total' => $all->count(),
                'design_m' => round((float) $all->sum('design_length_m'), 1),
                'pulled_m' => round((float) $all->filter(fn (Cable $c) => $c->atLeast('pulled'))->sum('pulled_length_m'), 1),
                'ends_terminated' => $all->sum(fn (Cable $c) => $c->endsTerminated()),
                'tested' => $all->filter(fn (Cable $c) => $c->atLeast('insulation_tested'))->count(),
            ],
        ]);
    }

    public static function options(Project $project): array
    {
        return [
            'systems' => ShipSystem::where('project_id', $project->id)->orderBy('code')->get(['id', 'code', 'name']),
            'zones' => Zone::where('project_id', $project->id)->orderBy('code')->get(['id', 'code', 'name']),
            'equipment' => Equipment::where('project_id', $project->id)->orderBy('tag_no')->get(['id', 'tag_no', 'name']),
            'materials' => Material::where('is_active', true)->orderBy('code')->get(['id', 'code', 'name']),
        ];
    }

    public function rows(ServerTableRequest $request, Project $project): JsonResponse
    {
        $query = Cable::query()
            ->with(['fromEquipment:id,tag_no', 'toEquipment:id,tag_no'])
            ->where('sb_cables.project_id', $project->id)
            ->leftJoin('sb_systems', 'sb_systems.id', '=', 'sb_cables.system_id')
            ->select(['sb_cables.*', 'sb_systems.code as system_code']);

        return ServerTableQuery::for($query)
            ->columns([
                'cable_no' => ['column' => 'sb_cables.cable_no'],
                'cable_type' => ['column' => 'sb_cables.cable_type'],
                'system_code' => ['column' => 'sb_systems.code'],
                'design_length_m' => ['type' => 'number', 'column' => 'sb_cables.design_length_m'],
                'pulled_length_m' => ['type' => 'number', 'column' => 'sb_cables.pulled_length_m'],
                'status' => ['type' => 'enum', 'column' => 'sb_cables.status'],
                'zone' => ['sort' => false, 'search' => false, 'apply' => fn ($q, $value) => $q->whereJsonContains('sb_cables.route', (string) (is_array($value) ? ($value['eq'] ?? '') : $value))],
                'system' => ['sort' => false, 'search' => false, 'apply' => function ($q, $value) use ($project) {
                    $system = ShipSystem::where('project_id', $project->id)->find((int) (is_array($value) ? ($value['eq'] ?? 0) : $value));
                    $system ? $q->whereIn('sb_cables.system_id', $system->subtreeIds()) : $q->whereIn('sb_cables.id', []);
                }],
            ])
            ->defaultSort('cable_no')
            ->respond($request, fn (Cable $c) => self::row($c) + ['system_code' => $c->system_code]);
    }

    public static function row(Cable $c): array
    {
        return [
            ...$c->only(['id', 'cable_no', 'cable_type', 'material_id', 'system_id', 'from_equipment_id', 'to_equipment_id', 'from_location', 'to_location',
                'design_length_m', 'pulled_length_m', 'status', 'insulation_resistance_mohm']),
            'route' => $c->route ?? [],
            'from' => $c->fromLabel(), 'to' => $c->toLabel(),
            'from_terminated' => $c->from_terminated_at !== null, 'to_terminated' => $c->to_terminated_at !== null,
            'pulled_at' => $c->pulled_at?->toDateString(), 'tested_at' => $c->tested_at?->toDateString(),
        ];
    }

    public function store(CableRequest $request, Project $project): RedirectResponse
    {
        $cable = Cable::create([...$request->validated(), 'project_id' => $project->id]);

        return back()->with('success', __('Cable :cable added.', ['cable' => $cable->cable_no]));
    }

    public function update(CableRequest $request, Cable $cable): RedirectResponse
    {
        $cable->update($request->validated());

        return back()->with('success', __('Cable :cable updated.', ['cable' => $cable->cable_no]));
    }

    public function destroy(Cable $cable): RedirectResponse
    {
        $cable->delete();

        return back()->with('success', __('Cable :cable deleted.', ['cable' => $cable->cable_no]));
    }

    /** Pull, terminate an end, record the insulation test, connect. */
    public function step(CableStepRequest $request, Cable $cable): RedirectResponse
    {
        $data = $request->validated();
        try {
            match ($data['step']) {
                'pull' => $this->cables->pull($cable, (float) $data['pulled_length_m']),
                'terminate' => $this->cables->terminate($cable, $data['end']),
                'test' => $this->cables->test($cable, (float) $data['insulation_resistance_mohm']),
                'connect' => $this->cables->connect($cable),
            };
        } catch (ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first());
        }

        return back()->with('success', match ($data['step']) {
            'pull' => __('Cable :cable pulled: :m m.', ['cable' => $cable->cable_no, 'm' => $cable->pulled_length_m]),
            'terminate' => __('Cable :cable: :end end terminated.', ['cable' => $cable->cable_no, 'end' => $data['end'] === 'from' ? $cable->fromLabel() : $cable->toLabel()]),
            'test' => __('Cable :cable passed the insulation test (:value MΩ).', ['cable' => $cable->cable_no, 'value' => $cable->insulation_resistance_mohm]),
            default => __('Cable :cable connected.', ['cable' => $cable->cable_no]),
        });
    }

    /**
     * The pulling list of a zone: the cables routed through it (or through
     * a compartment below it) that are not pulled yet, then the pulled ones.
     */
    public function pulling(Request $request, Project $project): Response
    {
        $zones = Zone::where('project_id', $project->id)->orderBy('code')->get(['id', 'code', 'name', 'parent_id']);
        $zone = $zones->firstWhere('id', $request->integer('zone')) ?? null;
        $rows = [];
        if ($zone) {
            $codes = $zones->whereIn('id', $zone->subtreeIds())->pluck('code')->all();
            $rows = Cable::with(['fromEquipment:id,tag_no', 'toEquipment:id,tag_no', 'system:id,code'])
                ->where('project_id', $project->id)
                ->where(fn ($q) => collect($codes)->each(fn ($code) => $q->orWhereJsonContains('route', $code)))
                ->get()
                ->sortBy([fn ($a, $b) => (int) $a->atLeast('pulled') <=> (int) $b->atLeast('pulled'), fn ($a, $b) => strnatcmp($a->cable_no, $b->cable_no)])
                ->map(fn (Cable $c) => self::row($c) + ['system_code' => $c->system?->code])
                ->values()->all();
        }

        return Inertia::render('shipbuilding/cables/Pulling', [
            'project' => ProjectController::header($project),
            'zones' => $zones->map(fn ($z) => $z->only(['id', 'code', 'name'])),
            'zone' => $zone?->only(['id', 'code', 'name']),
            'rows' => $rows,
        ]);
    }

    public static function statusLabel(string $status): string
    {
        return [
            'planned' => 'Planned', 'pulled' => 'Pulled', 'terminated_from' => 'One end terminated', 'terminated_to' => 'Both ends terminated',
            'insulation_tested' => 'Insulation tested', 'connected' => 'Connected',
        ][$status] ?? $status;
    }
}
