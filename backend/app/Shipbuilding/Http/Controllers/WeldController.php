<?php

namespace App\Shipbuilding\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\ServerTableRequest;
use App\Shipbuilding\Http\Requests\WeldJointRequest;
use App\Shipbuilding\Http\Requests\WeldRecordRequest;
use App\Shipbuilding\Http\Requests\WeldRejectRequest;
use App\Shipbuilding\Models\HullUnit;
use App\Shipbuilding\Models\Part;
use App\Shipbuilding\Models\PipeSpool;
use App\Shipbuilding\Models\Project;
use App\Shipbuilding\Models\WeldJoint;
use App\Shipbuilding\Models\WeldRecord;
use App\Shipbuilding\Models\Wps;
use App\Shipbuilding\Services\WeldRecordService;
use App\Support\ServerTable\ServerTableQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** A project's weld map: joints page by page (`?unit=` for one unit's subtree), their records and examination. */
class WeldController extends Controller
{
    public function __construct(private WeldRecordService $welds) {}

    public function index(Request $request, Project $project): Response
    {
        $unit = $request->integer('unit') ? HullUnit::where('project_id', $project->id)->find($request->integer('unit')) : null;

        return Inertia::render('shipbuilding/projects/Welds', [
            'project' => ProjectController::header($project),
            'unitFilter' => $unit ? ['id' => $unit->id, 'code' => $unit->code] : null,
            'units' => HullUnit::where('project_id', $project->id)->orderBy('code')->get(['id', 'code', 'name']),
            'wps' => Wps::where('status', 'approved')->orderBy('code')->get(['id', 'code', 'revision', 'process', 'joint_type']),
            'parts' => self::partOptions($project),
            'spools' => PipeSpool::where('project_id', $project->id)->orderBy('spool_no')->get(['id', 'spool_no', 'hull_unit_id']),
            'statuses' => WeldJoint::STATUSES,
            'positions' => Wps::POSITIONS,
            'jointTypes' => Wps::JOINT_TYPES,
        ]);
    }

    /** `/hull-units/{unit}/welds` — the weld map of one unit, inside its project. */
    public function forUnit(HullUnit $hullUnit): RedirectResponse
    {
        return to_route('admin.shipbuilding.projects.welds.index', ['project' => $hullUnit->project_id, 'unit' => $hullUnit->id]);
    }

    public function rows(ServerTableRequest $request, Project $project): JsonResponse
    {
        $welders = DB::table('sb_weld_records')
            ->join('workers', 'workers.id', '=', 'sb_weld_records.worker_id')
            ->whereNull('sb_weld_records.deleted_at')
            ->whereColumn('sb_weld_records.weld_joint_id', 'sb_weld_joints.id')
            ->selectRaw('COUNT(DISTINCT sb_weld_records.worker_id)');

        $query = WeldJoint::query()
            ->where('sb_weld_joints.project_id', $project->id)
            ->join('sb_hull_units', 'sb_hull_units.id', '=', 'sb_weld_joints.hull_unit_id')
            ->leftJoin('sb_wps', 'sb_wps.id', '=', 'sb_weld_joints.wps_id')
            ->leftJoin('sb_pipe_spools', 'sb_pipe_spools.id', '=', 'sb_weld_joints.spool_id')
            ->select(['sb_weld_joints.*', 'sb_hull_units.code as unit_code', 'sb_wps.code as wps_code', 'sb_wps.revision as wps_revision', 'sb_pipe_spools.spool_no'])
            ->selectSub($welders, 'welder_count');

        return ServerTableQuery::for($query)
            ->columns([
                'joint_no' => ['column' => 'sb_weld_joints.joint_no'],
                'unit_code' => ['column' => 'sb_hull_units.code'],
                'drawing_no' => ['column' => 'sb_weld_joints.drawing_no'],
                'joint_type' => ['type' => 'enum', 'column' => 'sb_weld_joints.joint_type'],
                'thickness_mm' => ['type' => 'number', 'column' => 'sb_weld_joints.thickness_mm'],
                'length_mm' => ['type' => 'number', 'column' => 'sb_weld_joints.length_mm'],
                'position' => ['type' => 'enum', 'column' => 'sb_weld_joints.position'],
                'wps_code' => ['column' => 'sb_wps.code'],
                'spool_no' => ['column' => 'sb_pipe_spools.spool_no'],
                'status' => ['type' => 'enum', 'column' => 'sb_weld_joints.status'],
                'repair_count' => ['type' => 'number', 'column' => 'sb_weld_joints.repair_count'],
                'unit' => ['sort' => false, 'search' => false, 'apply' => function ($q, $value) use ($project) {
                    $unit = HullUnit::where('project_id', $project->id)->find((int) (is_array($value) ? ($value['eq'] ?? 0) : $value));
                    $unit ? $q->where('sb_hull_units.path', 'like', $unit->path.'%') : $q->whereIn('sb_weld_joints.id', []);
                }],
            ])
            ->defaultSort('joint_no')
            ->respond($request, fn (WeldJoint $j) => [
                ...$j->only(['id', 'hull_unit_id', 'spool_id', 'joint_no', 'drawing_no', 'drawing_revision', 'joint_type', 'part_a_id', 'part_b_id', 'material_group',
                    'thickness_mm', 'length_mm', 'position', 'wps_id', 'ndt_requirements', 'status', 'repair_count']),
                'unit_code' => $j->unit_code,
                'spool_no' => $j->spool_no,
                'wps_label' => $j->wps_code ? "{$j->wps_code} rev {$j->wps_revision}" : null,
                'ndt' => WeldJoint::ndtLabel($j->ndt_requirements),
                'welder_count' => (int) $j->welder_count,
            ]);
    }

    public function store(WeldJointRequest $request, Project $project): RedirectResponse
    {
        $joint = WeldJoint::create([...$request->validated(), 'project_id' => $project->id]);

        return back()->with('success', __('Joint :joint added to the weld map.', ['joint' => $joint->joint_no]));
    }

    public function update(WeldJointRequest $request, WeldJoint $weldJoint): RedirectResponse
    {
        $weldJoint->update($request->validated());

        return back()->with('success', __('Joint :joint updated.', ['joint' => $weldJoint->joint_no]));
    }

    public function destroy(WeldJoint $weldJoint): RedirectResponse
    {
        if ($weldJoint->records()->exists()) {
            return back()->with('error', __('Joint :joint has weld records and stays on the map.', ['joint' => $weldJoint->joint_no]));
        }
        $weldJoint->delete();

        return back()->with('success', __('Joint :joint deleted.', ['joint' => $weldJoint->joint_no]));
    }

    public function fitted(WeldJoint $weldJoint): RedirectResponse
    {
        $this->welds->markFitted($weldJoint);

        return back()->with('success', __('Joint :joint fitted.', ['joint' => $weldJoint->joint_no]));
    }

    public function acceptVisual(WeldJoint $weldJoint): RedirectResponse
    {
        $this->welds->acceptVisual($weldJoint);

        return back()->with('success', $weldJoint->status === 'accepted'
            ? __('Joint :joint accepted.', ['joint' => $weldJoint->joint_no])
            : __('Joint :joint passed VT; NDT is still due.', ['joint' => $weldJoint->joint_no]));
    }

    public function rejectVisual(WeldRejectRequest $request, WeldJoint $weldJoint): RedirectResponse
    {
        $this->welds->rejectVisual($weldJoint, $request->validated('reason'), $request->user());

        return back()->with('success', __('Joint :joint rejected and sent to repair; its work package is blocked.', ['joint' => $weldJoint->joint_no]));
    }

    /** The joint's weld records, for the map's detail panel. */
    public function records(WeldJoint $weldJoint): JsonResponse
    {
        $weldJoint->load('partA:id,part_no,thickness_mm,material_id', 'partB:id,part_no,thickness_mm,material_id');

        return response()->json([
            'joint' => [
                'id' => $weldJoint->id, 'joint_no' => $weldJoint->joint_no, 'status' => $weldJoint->status,
                'material_group' => $weldJoint->effectiveMaterialGroup(), 'thickness_mm' => $weldJoint->effectiveThickness(),
                'parts' => collect([$weldJoint->partA, $weldJoint->partB])->filter()->pluck('part_no')->values(),
            ],
            'data' => $weldJoint->records()->with(['worker:id,code,name', 'wps:id,code,revision', 'consumableLot:id,lot_number', 'qualification:id,certificate_no'])->get()
                ->map(fn (WeldRecord $r) => [
                    'id' => $r->id, 'welded_at' => $r->welded_at?->format('Y-m-d H:i'), 'worker' => $r->worker?->name, 'worker_code' => $r->worker?->code,
                    'wps' => $r->wps?->label(), 'lot' => $r->consumableLot?->lot_number, 'certificate' => $r->qualification?->certificate_no,
                    'length_mm' => $r->length_mm, 'preheat_measured_c' => $r->preheat_measured_c, 'is_repair' => $r->is_repair,
                ]),
        ]);
    }

    public function storeRecord(WeldRecordRequest $request, WeldJoint $weldJoint): JsonResponse|RedirectResponse
    {
        $record = $this->welds->record($weldJoint, $request->validated(), $request->user());
        $message = __('Weld on :joint recorded for :worker.', ['joint' => $weldJoint->joint_no, 'worker' => $record->worker?->name]);

        return $request->wantsJson()
            ? response()->json(['message' => $message, 'record_id' => $record->id, 'joint_status' => $weldJoint->fresh()->status], 201)
            : back()->with('success', $message);
    }

    public function destroyRecord(WeldRecord $weldRecord): RedirectResponse
    {
        $this->welds->deleteRecord($weldRecord);

        return back()->with('success', __('Weld record removed.'));
    }

    /** Parts of the project for the joint form's part pickers, by part number. */
    public static function partOptions(Project $project): array
    {
        return Part::where('project_id', $project->id)->orderBy('part_no')->limit(2000)->get(['id', 'part_no'])->map(fn ($p) => ['id' => $p->id, 'part_no' => $p->part_no])->all();
    }
}
