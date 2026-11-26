<?php

namespace App\Shipbuilding\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Worker;
use App\Shipbuilding\Http\Requests\PlateScanRequest;
use App\Shipbuilding\Http\Requests\WeldOptionsRequest;
use App\Shipbuilding\Models\WeldJoint;
use App\Shipbuilding\Models\WorkerProfile;
use App\Shipbuilding\Models\Wps;
use App\Shipbuilding\Services\WeldRecordService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Recording a weld at the joint: scan the joint, scan the welder's badge,
 * pick a WPS (only the ones that cover the joint and the welder), scan the
 * consumable lot. The qualification check answers before anything is saved;
 * the record itself goes through the weld map's endpoint.
 */
class WeldStationController extends Controller
{
    public function __construct(private WeldRecordService $welds) {}

    public function index(Request $request): Response
    {
        $joint = $request->integer('joint') ? WeldJoint::with(['project:id,code', 'hullUnit:id,code', 'wps:id,code,revision', 'partA', 'partB'])->find($request->integer('joint')) : null;

        return Inertia::render('shipbuilding/welding/Station', [
            'workOrderId' => $request->integer('work_order') ?: null,
            'initialJoint' => $joint ? self::payload($joint) : null,
        ]);
    }

    /** Joints with the scanned number (a number used in two projects gives a choice). */
    public function joint(PlateScanRequest $request): JsonResponse
    {
        $joints = WeldJoint::with(['project:id,code', 'hullUnit:id,code', 'wps:id,code,revision', 'partA', 'partB'])
            ->where('joint_no', trim($request->validated('code')))->limit(10)->get();
        if ($joints->isEmpty()) {
            return response()->json(['message' => __('No joint ":code".', ['code' => $request->validated('code')])], 404);
        }

        return response()->json(['data' => $joints->map(fn (WeldJoint $j) => self::payload($j))->values()]);
    }

    public static function payload(WeldJoint $j): array
    {
        return [
            'id' => $j->id, 'joint_no' => $j->joint_no, 'project_code' => $j->project?->code, 'unit_code' => $j->hullUnit?->code,
            'joint_type' => $j->joint_type, 'position' => $j->position, 'material_group' => $j->effectiveMaterialGroup(),
            'thickness_mm' => $j->effectiveThickness(), 'length_mm' => $j->length_mm, 'status' => $j->status, 'repair_count' => $j->repair_count,
            'wps' => $j->wps?->label(), 'ndt' => WeldJoint::ndtLabel($j->ndt_requirements),
        ];
    }

    /** The welder behind a badge number or worker code. */
    public function worker(PlateScanRequest $request): JsonResponse
    {
        $code = trim($request->validated('code'));
        $workerId = WorkerProfile::where('badge_no', $code)->value('worker_id') ?? Worker::where('code', $code)->value('id');
        $worker = $workerId ? Worker::find($workerId) : null;
        if (! $worker) {
            return response()->json(['message' => __('No welder with badge ":code".', ['code' => $code])], 404);
        }

        return response()->json(['data' => ['id' => $worker->id, 'code' => $worker->code, 'name' => $worker->name]]);
    }

    /** The WPS this welder may use on the joint; when there is none, why not. */
    public function options(WeldOptionsRequest $request, WeldJoint $weldJoint): JsonResponse
    {
        $worker = Worker::findOrFail($request->integer('worker_id'));
        $options = $this->welds->wpsOptions($weldJoint, $worker);
        $why = [];
        if ($options->isEmpty()) {
            $candidate = $weldJoint->wps ?? Wps::where('status', 'approved')->where('joint_type', $weldJoint->joint_type)->orderBy('code')->first();
            // Why not: the check against the joint's own WPS (or the first that could fit), lot not scanned yet.
            $problems = $candidate ? collect($this->welds->check($weldJoint, $worker, $candidate, null)['problems'])->except('consumable_lot')->flatten()->all() : [];
            $why = $problems ?: [__('No approved WPS covers this joint.')];
        }

        return response()->json([
            'data' => $options->map(fn (Wps $w) => [
                'id' => $w->id, 'label' => $w->label(), 'process' => $w->process, 'consumable' => $w->consumable?->code ?? $w->consumable_classification,
                'needs_lot' => $w->consumable_material_id !== null, 'preheat_min_c' => $w->preheat_min_c,
            ])->values(),
            'problems' => array_values(array_unique($why)),
        ]);
    }
}
