<?php

namespace App\Shipbuilding\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Warehouse;
use App\Shipbuilding\Http\Requests\PlateScanRequest;
use App\Shipbuilding\Models\Nest;
use App\Shipbuilding\Models\NestPart;
use App\Shipbuilding\Models\SteelLotDetail;
use App\Shipbuilding\Models\SteelSpec;
use App\Shipbuilding\Services\NestingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The cutting machine's screen: scan the nest, scan the plate, cut, then
 * register the remnants and print their labels. It stays on one page and
 * talks JSON, so the operator never waits for a page load between scans.
 */
class CuttingStationController extends Controller
{
    public function __construct(private NestingService $nesting) {}

    public function index(Request $request): Response
    {
        $nest = $request->integer('nest') ? Nest::find($request->integer('nest')) : null;

        return Inertia::render('shipbuilding/cutting-station/Index', [
            'initialNest' => $nest ? self::payload($nest) : null,
            'warehouses' => Warehouse::where('is_active', true)->orderBy('code')->get(['id', 'code', 'name']),
        ]);
    }

    /** Every nest with the scanned number — usually one; a number used in two projects gives a choice. */
    public function lookup(PlateScanRequest $request): JsonResponse
    {
        $nests = Nest::where('nest_no', trim($request->validated('code')))
            ->orderByRaw("CASE status WHEN 'released' THEN 0 WHEN 'planned' THEN 1 ELSE 2 END")
            ->limit(10)->get();

        if ($nests->isEmpty()) {
            return response()->json(['message' => __('No nest ":code".', ['code' => $request->validated('code')])], 404);
        }

        return response()->json(['data' => $nests->map(fn (Nest $n) => self::payload($n))->values()]);
    }

    /** What the scanned plate is and whether the nest may be cut from it — nothing is written. */
    public function check(PlateScanRequest $request, Nest $nest): JsonResponse
    {
        $check = $this->nesting->checkPlate($nest, $request->validated('code'));
        $lot = $check['lot'];
        $detail = $lot ? SteelLotDetail::where('material_lot_id', $lot->id)->first() : null;
        $spec = $lot ? SteelSpec::where('material_id', $lot->material_id)->first() : null;

        return response()->json([
            'ok' => $check['problems'] === [],
            'problems' => $check['problems'],
            'plate' => $lot ? [
                'lot_number' => $lot->lot_number,
                'remnant_no' => $check['remnant']?->remnant_no,
                'remnant_size' => $check['remnant'] ? [$check['remnant']->length_mm, $check['remnant']->width_mm] : null,
                'material_code' => $lot->material?->code,
                'grade' => $spec?->grade,
                'thickness_mm' => $spec?->thickness_mm,
                'heat_no' => $detail?->heat_no,
                'certificate_type' => $detail?->certificate_type,
                'status' => $lot->status,
                'consume' => $check['consume'],
                'unit' => $lot->unit_of_measure ?: $lot->material?->unit_of_measure,
            ] : null,
        ]);
    }

    public function cut(PlateScanRequest $request, Nest $nest): JsonResponse
    {
        $nest = $this->nesting->cut($nest, $request->validated('code'), $request->user());

        return response()->json([
            'message' => __('Nest :nest cut. Its parts carry heat :heat.', [
                'nest' => $nest->nest_no,
                'heat' => SteelLotDetail::where('material_lot_id', $nest->material_lot_id)->value('heat_no') ?? '—',
            ]),
            'nest' => self::payload($nest->refresh()),
        ]);
    }

    /** Everything the station shows about a nest. */
    public static function payload(Nest $nest): array
    {
        $nest->loadMissing(['project:id,code', 'material:id,code,name', 'workstation:id,code', 'materialLot:id,lot_number']);
        $spec = SteelSpec::where('material_id', $nest->material_id)->first();

        return [
            ...NestController::row($nest),
            'project_code' => $nest->project?->code,
            'material_code' => $nest->material?->code,
            'material_name' => $nest->material?->name,
            'grade' => $spec?->grade,
            'thickness_mm' => $spec?->thickness_mm,
            'workstation_code' => $nest->workstation?->code,
            'lot_number' => $nest->materialLot?->lot_number,
            'heat_no' => $nest->material_lot_id ? SteelLotDetail::where('material_lot_id', $nest->material_lot_id)->value('heat_no') : null,
            'parts' => $nest->nestParts()->with('part.hullUnit:id,code')->get()->sortBy('part.part_no')->values()->map(fn (NestPart $np) => [
                'part_no' => $np->part?->part_no,
                'unit_code' => $np->part?->hullUnit?->code,
                'quantity' => $np->quantity,
                'needs_forming' => (bool) $np->part?->needs_forming,
            ]),
            'remnants' => $nest->remnants()->orderBy('remnant_no')->get(['id', 'remnant_no', 'length_mm', 'width_mm', 'area_m2', 'status']),
        ];
    }
}
