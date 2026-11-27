<?php

namespace App\Shipbuilding\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Shipbuilding\Http\Requests\PlateScanRequest;
use App\Shipbuilding\Http\Requests\SpoolInstallRequest;
use App\Shipbuilding\Models\PipeSpool;
use App\Shipbuilding\Models\Zone;
use App\Shipbuilding\Services\SpoolService;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Installing a spool on board: scan the spool tag, scan the zone label where
 * it goes in. A zone other than the planned one (or a compartment below it)
 * is refused before anything is saved.
 */
class SpoolStationController extends Controller
{
    public function __construct(private SpoolService $spools) {}

    public function index(): Response
    {
        return Inertia::render('shipbuilding/spools/Station');
    }

    /** Spools with the scanned number (a number used in two projects gives a choice). */
    public function spool(PlateScanRequest $request): JsonResponse
    {
        $spools = PipeSpool::with(['project:id,code', 'zone:id,code,name', 'system:id,code,name', 'hullUnit:id,code'])
            ->where('spool_no', trim($request->validated('code')))->limit(10)->get();
        if ($spools->isEmpty()) {
            return response()->json(['message' => __('No spool ":code".', ['code' => $request->validated('code')])], 404);
        }

        return response()->json(['data' => $spools->map(fn (PipeSpool $s) => self::payload($s))->values()]);
    }

    public static function payload(PipeSpool $s): array
    {
        return [
            'id' => $s->id, 'spool_no' => $s->spool_no, 'project_code' => $s->project?->code, 'status' => $s->status,
            'zone' => $s->zone ? ['code' => $s->zone->code, 'name' => $s->zone->name] : null,
            'system' => $s->system ? "{$s->system->code} {$s->system->name}" : null,
            'unit_code' => $s->hullUnit?->code, 'nominal_diameter' => $s->nominal_diameter, 'line_class' => $s->line_class,
            'iso' => trim(($s->iso_drawing_no ?? '').' '.($s->iso_revision ? "rev. {$s->iso_revision}" : '')) ?: null,
            'location' => $s->location, 'installed_at' => $s->installed_at?->toDateTimeString(),
        ];
    }

    public function install(SpoolInstallRequest $request, PipeSpool $spool): JsonResponse
    {
        $zone = Zone::where('project_id', $spool->project_id)->where('code', trim($request->validated('zone')))->first();
        if (! $zone) {
            return response()->json(['message' => __('No zone ":code" in this project.', ['code' => $request->validated('zone')]), 'errors' => ['zone' => [__('Unknown zone.')]]], 422);
        }
        try {
            $this->spools->install($spool, $zone, $request->user());
        } catch (ValidationException $e) {
            return response()->json(['message' => collect($e->errors())->flatten()->first(), 'errors' => $e->errors()], 422);
        }

        return response()->json([
            'message' => __('Spool :spool installed in :zone.', ['spool' => $spool->spool_no, 'zone' => $zone->code]),
            'data' => self::payload($spool->fresh(['project', 'zone', 'system', 'hullUnit'])),
        ]);
    }
}
