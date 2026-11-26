<?php

namespace App\Shipbuilding\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\ServerTableRequest;
use App\Models\Warehouse;
use App\Services\Packaging\LabelGenerator;
use App\Shipbuilding\Http\Requests\RemnantLabelsRequest;
use App\Shipbuilding\Http\Requests\RemnantRequest;
use App\Shipbuilding\Models\Nest;
use App\Shipbuilding\Models\Remnant;
use App\Shipbuilding\Models\SteelLotDetail;
use App\Shipbuilding\Models\SteelSpec;
use App\Shipbuilding\Services\NestingService;
use App\Support\ServerTable\ServerTableQuery;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The yard's stock of offcuts. Each one keeps the lot — so the heat number
 * and certificate — of the plate it was cut from; search by grade, thickness
 * and minimum size finds one big enough for the next nest.
 */
class RemnantController extends Controller
{
    public function __construct(private NestingService $nesting) {}

    public function index(): Response
    {
        return Inertia::render('shipbuilding/remnants/Index', [
            'warehouses' => Warehouse::where('is_active', true)->orderBy('code')->get(['id', 'code', 'name']),
            'statuses' => Remnant::STATUSES,
            'grades' => SteelSpec::query()->distinct()->orderBy('grade')->pluck('grade'),
        ]);
    }

    public function rows(ServerTableRequest $request): JsonResponse
    {
        $query = Remnant::query()
            ->join('material_lots', 'material_lots.id', '=', 'sb_remnants.material_lot_id')
            ->join('materials', 'materials.id', '=', 'material_lots.material_id')
            ->leftJoin('sb_steel_specs', function ($join) {
                $join->on('sb_steel_specs.material_id', '=', 'material_lots.material_id')->whereNull('sb_steel_specs.deleted_at');
            })
            ->leftJoin('sb_steel_lot_details', 'sb_steel_lot_details.material_lot_id', '=', 'sb_remnants.material_lot_id')
            ->leftJoin('sb_nests', 'sb_nests.id', '=', 'sb_remnants.nest_id')
            ->leftJoin('sb_projects', 'sb_projects.id', '=', 'sb_nests.project_id')
            ->leftJoin('sb_nests as used_nests', 'used_nests.id', '=', 'sb_remnants.used_in_nest_id')
            ->leftJoin('warehouses', 'warehouses.id', '=', 'sb_remnants.warehouse_id')
            ->select([
                'sb_remnants.*', 'material_lots.lot_number', 'materials.code as material_code', 'sb_steel_specs.grade',
                'sb_steel_specs.thickness_mm', 'sb_steel_lot_details.heat_no', 'sb_nests.nest_no', 'sb_projects.code as project_code',
                'used_nests.nest_no as used_in_nest_no', 'warehouses.code as warehouse_code',
            ]);

        return ServerTableQuery::for($query)
            ->columns([
                'remnant_no' => ['column' => 'sb_remnants.remnant_no'],
                'grade' => ['type' => 'enum', 'column' => 'sb_steel_specs.grade'],
                'thickness_mm' => ['type' => 'number', 'column' => 'sb_steel_specs.thickness_mm'],
                'length_mm' => ['type' => 'number', 'column' => 'sb_remnants.length_mm'],
                'width_mm' => ['type' => 'number', 'column' => 'sb_remnants.width_mm'],
                'area_m2' => ['type' => 'number', 'column' => 'sb_remnants.area_m2'],
                'heat_no' => ['column' => 'sb_steel_lot_details.heat_no'],
                'lot_number' => ['column' => 'material_lots.lot_number'],
                'material_code' => ['column' => 'materials.code'],
                'nest_no' => ['column' => 'sb_nests.nest_no'],
                'warehouse_code' => ['column' => 'warehouses.code'],
                'status' => ['type' => 'enum', 'column' => 'sb_remnants.status'],
                'created_at' => ['type' => 'date', 'column' => 'sb_remnants.created_at'],
            ])
            ->defaultSort('created_at', 'desc')
            ->respond($request, fn (Remnant $r) => [
                ...$r->only(['id', 'remnant_no', 'nest_id', 'length_mm', 'width_mm', 'area_m2', 'status', 'warehouse_id', 'used_in_nest_id']),
                'lot_number' => $r->lot_number,
                'material_code' => $r->material_code,
                'grade' => $r->grade,
                'thickness_mm' => $r->thickness_mm,
                'heat_no' => $r->heat_no,
                'nest_no' => $r->nest_no,
                'project_code' => $r->project_code,
                'used_in_nest_no' => $r->used_in_nest_no,
                'warehouse_code' => $r->warehouse_code,
                'created_at' => $r->created_at?->toDateString(),
            ]);
    }

    /** Register an offcut of a cut nest — JSON for the cutting station, a redirect for the nest page. */
    public function store(RemnantRequest $request, Nest $nest): JsonResponse|RedirectResponse
    {
        $remnant = $this->nesting->registerRemnant($nest, $request->validated());
        $message = __('Remnant :remnant registered.', ['remnant' => $remnant->remnant_no]);

        return $request->wantsJson()
            ? response()->json(['message' => $message, 'remnant' => $remnant->only(['id', 'remnant_no', 'length_mm', 'width_mm', 'area_m2', 'status'])], 201)
            : back()->with('success', $message);
    }

    public function update(RemnantRequest $request, Remnant $remnant): RedirectResponse
    {
        if ($remnant->status !== 'available') {
            return back()->with('error', __('Only an available remnant can be changed.'));
        }
        $remnant->update($request->validated());

        return back()->with('success', __('Remnant :remnant updated.', ['remnant' => $remnant->remnant_no]));
    }

    public function scrap(Remnant $remnant): RedirectResponse
    {
        if ($remnant->status !== 'available') {
            return back()->with('error', __('Only an available remnant can be scrapped.'));
        }
        $remnant->update(['status' => 'scrapped']);

        return back()->with('success', __('Remnant :remnant scrapped.', ['remnant' => $remnant->remnant_no]));
    }

    /** A remnant registered by mistake; one already nested is part of the record and stays. */
    public function destroy(Remnant $remnant): RedirectResponse
    {
        if ($remnant->status === 'used') {
            return back()->with('error', __('A used remnant is part of the traceability record and cannot be deleted.'));
        }
        $remnant->delete();

        return back()->with('success', __('Remnant :remnant deleted.', ['remnant' => $remnant->remnant_no]));
    }

    /** One 100 × 50 mm label per remnant: number as barcode and QR, grade, thickness, size and heat. */
    public function labels(RemnantLabelsRequest $request, LabelGenerator $generator): HttpResponse
    {
        $remnants = Remnant::with(['materialLot.material', 'nest'])->whereIn('id', $request->validated('ids'))->orderBy('remnant_no')->get();
        abort_if($remnants->isEmpty(), 404);

        $labels = $remnants->map(function (Remnant $r) use ($generator) {
            $spec = SteelSpec::where('material_id', $r->materialLot?->material_id)->first();

            return [
                'remnant_no' => $r->remnant_no,
                'grade' => trim(($spec?->grade ?? $r->materialLot?->material?->code ?? '').($spec?->thickness_mm ? ' · '.rtrim(rtrim((string) $spec->thickness_mm, '0'), '.').' mm' : '')),
                'size' => rtrim(rtrim((string) $r->length_mm, '0'), '.').' × '.rtrim(rtrim((string) $r->width_mm, '0'), '.').' mm',
                'heat' => SteelLotDetail::where('material_lot_id', $r->material_lot_id)->value('heat_no'),
                'lot' => $r->materialLot?->lot_number,
                'nest' => $r->nest?->nest_no,
                'barcode' => $generator->barcodePng($r->remnant_no, 'code128'),
                'qr' => $generator->qrPng($r->remnant_no, 200),
            ];
        });

        $pt = fn (float $mm) => $mm * 2.834645669;

        return Pdf::loadView('shipbuilding.pdf.remnant-labels', ['labels' => $labels])
            ->setPaper([0, 0, $pt(100), $pt(50)])
            ->stream('remnant-labels.pdf');
    }
}
