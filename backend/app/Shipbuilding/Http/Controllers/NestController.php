<?php

namespace App\Shipbuilding\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\ServerTableRequest;
use App\Models\Material;
use App\Models\Warehouse;
use App\Models\Workstation;
use App\Shipbuilding\Http\Requests\NestPartRequest;
use App\Shipbuilding\Http\Requests\NestRequest;
use App\Shipbuilding\Http\Requests\PartSearchRequest;
use App\Shipbuilding\Models\Nest;
use App\Shipbuilding\Models\NestPart;
use App\Shipbuilding\Models\Part;
use App\Shipbuilding\Models\Project;
use App\Shipbuilding\Models\SteelLotDetail;
use App\Shipbuilding\Models\SteelSpec;
use App\Shipbuilding\Services\NestingService;
use App\Support\ServerTable\ServerTableQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** A project's nests: the list, one nest with its parts, and its way to the shop floor. */
class NestController extends Controller
{
    public function __construct(private NestingService $nesting) {}

    public function index(Project $project): Response
    {
        return Inertia::render('shipbuilding/projects/Nests', [
            'project' => ProjectController::header($project),
            ...self::formOptions(),
        ]);
    }

    public function rows(ServerTableRequest $request, Project $project): JsonResponse
    {
        $query = Nest::query()
            ->where('sb_nests.project_id', $project->id)
            ->join('materials', 'materials.id', '=', 'sb_nests.material_id')
            ->leftJoin('material_lots', 'material_lots.id', '=', 'sb_nests.material_lot_id')
            ->leftJoin('sb_steel_lot_details', 'sb_steel_lot_details.material_lot_id', '=', 'sb_nests.material_lot_id')
            ->leftJoin('workstations', 'workstations.id', '=', 'sb_nests.workstation_id')
            ->select([
                'sb_nests.*', 'materials.code as material_code', 'material_lots.lot_number', 'sb_steel_lot_details.heat_no',
                'workstations.code as workstation_code',
            ])
            ->selectSub(NestPart::query()->whereColumn('sb_nest_parts.nest_id', 'sb_nests.id')->selectRaw('COALESCE(SUM(quantity), 0)'), 'piece_count');

        return ServerTableQuery::for($query)
            ->columns([
                'nest_no' => ['column' => 'sb_nests.nest_no'],
                'material_code' => ['column' => 'materials.code'],
                'workstation_code' => ['column' => 'workstations.code'],
                'program_ref' => ['column' => 'sb_nests.program_ref'],
                'plate_length_mm' => ['type' => 'number', 'column' => 'sb_nests.plate_length_mm', 'search' => false],
                'utilisation_pct' => ['type' => 'number', 'column' => 'sb_nests.utilisation_pct'],
                'status' => ['type' => 'enum', 'column' => 'sb_nests.status'],
                'lot_number' => ['column' => 'material_lots.lot_number'],
                'heat_no' => ['column' => 'sb_steel_lot_details.heat_no'],
                'cut_at' => ['type' => 'date', 'column' => 'sb_nests.cut_at'],
            ])
            ->defaultSort('nest_no')
            ->respond($request, fn (Nest $n) => [
                ...self::row($n),
                'material_code' => $n->material_code,
                'workstation_code' => $n->workstation_code,
                'lot_number' => $n->lot_number,
                'heat_no' => $n->heat_no,
                'piece_count' => (int) $n->piece_count,
            ]);
    }

    public function store(NestRequest $request, Project $project): RedirectResponse
    {
        $nest = Nest::create([...$request->validated(), 'project_id' => $project->id]);

        return to_route('admin.shipbuilding.nests.show', $nest)->with('success', __('Nest :nest created. Add its parts next.', ['nest' => $nest->nest_no]));
    }

    public function show(Nest $nest): Response
    {
        $nest->load(['project', 'material:id,code,name', 'workstation:id,code,name', 'materialLot:id,lot_number,status', 'sourceRemnant:id,remnant_no', 'cutBy:id,name']);
        $spec = SteelSpec::where('material_id', $nest->material_id)->first();
        $detail = $nest->material_lot_id ? SteelLotDetail::where('material_lot_id', $nest->material_lot_id)->first() : null;

        return Inertia::render('shipbuilding/nests/Show', [
            'project' => ProjectController::header($nest->project),
            'nest' => [
                ...self::row($nest),
                'material_code' => $nest->material?->code,
                'material_name' => $nest->material?->name,
                'grade' => $spec?->grade,
                'thickness_mm' => $spec?->thickness_mm,
                'workstation' => $nest->workstation ? trim($nest->workstation->code.' — '.$nest->workstation->name) : null,
                'lot_number' => $nest->materialLot?->lot_number,
                'heat_no' => $detail?->heat_no,
                'certificate_type' => $detail?->certificate_type,
                'source_remnant_no' => $nest->sourceRemnant?->remnant_no,
                'cut_by' => $nest->cutBy?->name,
                'plate_area_m2' => $nest->plateAreaM2(),
            ],
            'parts' => $nest->nestParts()->with('part.hullUnit:id,code')->get()->sortBy('part.part_no')->values()->map(fn (NestPart $np) => [
                'id' => $np->id,
                'part_id' => $np->part_id,
                'quantity' => $np->quantity,
                'part_no' => $np->part?->part_no,
                'unit_code' => $np->part?->hullUnit?->code,
                'part_type' => $np->part?->part_type,
                'length_mm' => $np->part?->length_mm,
                'width_mm' => $np->part?->width_mm,
                'net_weight_kg' => $np->part?->net_weight_kg,
                'part_quantity' => $np->part?->quantity,
                'status' => $np->part?->status,
                'needs_forming' => (bool) $np->part?->needs_forming,
            ]),
            'remnants' => $nest->remnants()->with('warehouse:id,code')->orderBy('remnant_no')->get()->map(fn ($r) => [
                ...$r->only(['id', 'remnant_no', 'length_mm', 'width_mm', 'area_m2', 'status', 'warehouse_id']),
                'warehouse_code' => $r->warehouse?->code,
            ]),
            'warehouses' => Warehouse::where('is_active', true)->orderBy('code')->get(['id', 'code', 'name']),
            ...self::formOptions(),
        ]);
    }

    public function update(NestRequest $request, Nest $nest): RedirectResponse
    {
        if ($nest->status !== 'planned') {
            return back()->with('error', __('Only a planned nest can be changed. Take it back to planning first.'));
        }
        $nest->update($request->validated());

        return back()->with('success', __('Nest :nest updated.', ['nest' => $nest->nest_no]));
    }

    public function destroy(Nest $nest): RedirectResponse
    {
        $this->nesting->delete($nest);

        return to_route('admin.shipbuilding.projects.nests.index', $nest->project_id)->with('success', __('Nest :nest deleted.', ['nest' => $nest->nest_no]));
    }

    public function release(Nest $nest): RedirectResponse
    {
        $this->nesting->release($nest);

        return back()->with('success', __('Nest :nest released to the shop floor.', ['nest' => $nest->nest_no]));
    }

    public function reopen(Nest $nest): RedirectResponse
    {
        $this->nesting->reopen($nest);

        return back()->with('success', __('Nest :nest is back in planning.', ['nest' => $nest->nest_no]));
    }

    public function cancel(Nest $nest): RedirectResponse
    {
        $this->nesting->cancel($nest);

        return back()->with('success', __('Nest :nest cancelled. Its parts can be nested again.', ['nest' => $nest->nest_no]));
    }

    public function storePart(NestPartRequest $request, Nest $nest): RedirectResponse
    {
        $part = Part::findOrFail($request->integer('part_id'));
        $this->nesting->addPart($nest, $part, $request->integer('quantity'));

        return back()->with('success', __(':part placed on :nest.', ['part' => $part->part_no, 'nest' => $nest->nest_no]));
    }

    public function destroyPart(Nest $nest, NestPart $nestPart): RedirectResponse
    {
        abort_unless($nestPart->nest_id === $nest->id, 404);
        $this->nesting->removePart($nestPart);

        return back()->with('success', __(':part taken off :nest.', ['part' => $nestPart->part?->part_no, 'nest' => $nest->nest_no]));
    }

    /** Parts of the nest's project and material that still have pieces to nest, for the part picker. */
    public function candidates(PartSearchRequest $request, Nest $nest): JsonResponse
    {
        $placed = NestPart::query()
            ->join('sb_nests', 'sb_nests.id', '=', 'sb_nest_parts.nest_id')
            ->whereNull('sb_nests.deleted_at')
            ->whereIn('sb_nests.status', ['planned', 'released', 'cut'])
            ->where('sb_nest_parts.nest_id', '!=', $nest->id)
            ->groupBy('sb_nest_parts.part_id')
            ->select('sb_nest_parts.part_id', DB::raw('SUM(sb_nest_parts.quantity) AS placed'));

        $search = (string) $request->validated('search', '');

        $parts = Part::query()
            ->where('sb_parts.project_id', $nest->project_id)
            ->where(fn ($q) => $q->where('sb_parts.material_id', $nest->material_id)->orWhereNull('sb_parts.material_id'))
            ->whereIn('sb_parts.status', ['planned', 'nested'])
            ->leftJoinSub($placed, 'placed', 'placed.part_id', '=', 'sb_parts.id')
            ->join('sb_hull_units', 'sb_hull_units.id', '=', 'sb_parts.hull_unit_id')
            ->whereRaw('sb_parts.quantity > COALESCE(placed.placed, 0)')
            ->when($search !== '', fn ($q) => $q->whereRaw("sb_parts.part_no LIKE ? ESCAPE '\\'", ['%'.addcslashes($search, '%_\\').'%']))
            ->orderBy('sb_parts.part_no')
            ->limit(30)
            ->get(['sb_parts.*', 'sb_hull_units.code as unit_code', DB::raw('COALESCE(placed.placed, 0) AS placed')]);

        return response()->json(['data' => $parts->map(fn (Part $p) => [
            'id' => $p->id,
            'part_no' => $p->part_no,
            'unit_code' => $p->unit_code,
            'length_mm' => $p->length_mm,
            'width_mm' => $p->width_mm,
            'remaining' => $p->quantity - (int) $p->placed,
        ])]);
    }

    /** The plain fields of a nest, shared by the list, the detail page and the cutting station. */
    public static function row(Nest $nest): array
    {
        return [
            ...$nest->only(['id', 'project_id', 'nest_no', 'material_id', 'workstation_id', 'plate_length_mm', 'plate_width_mm', 'utilisation_pct', 'program_ref', 'status']),
            'released_at' => $nest->released_at?->toIso8601String(),
            'cut_at' => $nest->cut_at?->toIso8601String(),
        ];
    }

    /** Materials (steel ones first) and cutting machines for the nest form. */
    private static function formOptions(): array
    {
        $steel = SteelSpec::pluck('grade', 'material_id');

        return [
            'materials' => Material::where('is_active', true)->orderBy('code')->get(['id', 'code', 'name'])
                ->sortBy(fn ($m) => $steel->has($m->id) ? 0 : 1)->values()
                ->map(fn ($m) => ['id' => $m->id, 'code' => $m->code, 'name' => $m->name, 'grade' => $steel[$m->id] ?? null]),
            'workstations' => Workstation::where('is_active', true)->orderBy('code')->get(['id', 'code', 'name']),
            'statuses' => Nest::STATUSES,
        ];
    }
}
