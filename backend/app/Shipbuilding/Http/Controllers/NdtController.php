<?php

namespace App\Shipbuilding\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Shipbuilding\Http\Requests\NdtRequestRequest;
use App\Shipbuilding\Http\Requests\NdtResultRequest;
use App\Shipbuilding\Http\Requests\NdtSettingsRequest;
use App\Shipbuilding\Models\NdtRequest;
use App\Shipbuilding\Models\NdtRequestJoint;
use App\Shipbuilding\Models\NdtResult;
use App\Shipbuilding\Models\Project;
use App\Shipbuilding\Models\QualificationType;
use App\Shipbuilding\Models\WeldJoint;
use App\Shipbuilding\Models\WorkerQualification;
use App\Shipbuilding\Services\NdtService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/** A project's NDT: the backlog per method, the requests, and the results entered on each. */
class NdtController extends Controller
{
    public function __construct(private NdtService $ndt) {}

    public function index(Project $project): Response
    {
        $due = collect(NdtRequest::METHODS)->mapWithKeys(fn (string $m) => [$m => $this->ndt->dueJoints($project, $m)->map(fn ($d) => [
            'id' => $d['joint']->id, 'joint_no' => $d['joint']->joint_no, 'unit_code' => $d['joint']->hullUnit?->code,
            'length_mm' => $d['joint']->length_mm, 'extent_pct' => $d['extent_pct'], 'extent_mm' => $d['extent_mm'], 'status' => $d['joint']->status,
        ])->values()])->filter(fn ($rows) => $rows->isNotEmpty());

        return Inertia::render('shipbuilding/projects/Ndt', [
            'project' => [...ProjectController::header($project), 'ndt_extension_joints' => $project->ndt_extension_joints],
            'due' => $due,
            'requests' => NdtRequest::with(['company:id,name', 'extensionOf:id,request_no'])->withCount(['requestJoints', 'results'])
                ->where('project_id', $project->id)->orderByDesc('requested_at')->get()
                ->map(fn (NdtRequest $r) => [
                    ...$r->only(['id', 'request_no', 'method', 'status', 'notes']),
                    'requested_at' => $r->requested_at?->toDateString(),
                    'company' => $r->company?->name,
                    'extension_of' => $r->extensionOf?->request_no,
                    'joints' => $r->request_joints_count,
                    'results' => $r->results_count,
                    'rejected' => NdtResult::where('ndt_request_id', $r->id)->where('result', 'rejected')->count(),
                ]),
            'companies' => Company::where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(NdtRequestRequest $request, Project $project): RedirectResponse
    {
        $ndt = $this->ndt->createRequest($project, $request->validated('method'), $request->validated('joints'), $request->user(),
            $request->validated('ndt_company_id'), $request->validated('notes'));

        return to_route('admin.shipbuilding.ndt-requests.show', $ndt)->with('success', __('NDT request :request created for :n joints.', ['request' => $ndt->request_no, 'n' => count($request->validated('joints'))]));
    }

    public function show(NdtRequest $ndtRequest): Response
    {
        $ndtRequest->load(['project', 'company:id,name', 'extensionOf:id,request_no', 'requestedBy:id,name']);
        $results = NdtResult::with(['inspector:id,code,name'])->where('ndt_request_id', $ndtRequest->id)->orderBy('examined_at')->get()->groupBy('weld_joint_id');

        return Inertia::render('shipbuilding/ndt/Show', [
            'project' => ProjectController::header($ndtRequest->project),
            'request' => [
                ...$ndtRequest->only(['id', 'request_no', 'method', 'status', 'notes']),
                'requested_at' => $ndtRequest->requested_at?->format('Y-m-d H:i'),
                'requested_by' => $ndtRequest->requestedBy?->name,
                'company' => $ndtRequest->company?->name,
                'extension_of' => $ndtRequest->extensionOf ? ['id' => $ndtRequest->extensionOf->id, 'request_no' => $ndtRequest->extensionOf->request_no] : null,
                'extensions' => NdtRequest::where('extension_of_id', $ndtRequest->id)->get(['id', 'request_no']),
            ],
            'joints' => NdtRequestJoint::with('joint.hullUnit:id,code', 'joint.records.worker:id,name')->where('ndt_request_id', $ndtRequest->id)->get()
                ->map(fn (NdtRequestJoint $line) => [
                    'weld_joint_id' => $line->weld_joint_id,
                    'joint_no' => $line->joint?->joint_no,
                    'unit_code' => $line->joint?->hullUnit?->code,
                    'joint_type' => $line->joint?->joint_type,
                    'thickness_mm' => $line->joint?->effectiveThickness(),
                    'length_mm' => $line->joint?->length_mm,
                    'extent_mm' => $line->extent_mm,
                    'sample' => $line->isSample(),
                    'status' => $line->joint?->status,
                    'welders' => $line->joint?->records->pluck('worker.name')->filter()->unique()->values(),
                    'results' => ($results[$line->weld_joint_id] ?? collect())->map(fn (NdtResult $r) => [
                        'id' => $r->id, 'result' => $r->result, 'defect_code' => $r->defect_code, 'defect_position_mm' => $r->defect_position_mm,
                        'defect_length_mm' => $r->defect_length_mm, 'report_no' => $r->report_no, 'examined_at' => $r->examined_at?->format('Y-m-d H:i'),
                        'inspector' => $r->inspector?->name,
                    ])->values(),
                ])->sortBy('joint_no', SORT_NATURAL)->values(),
            // Inspectors: anyone holding an NDT qualification for the method.
            'inspectors' => WorkerQualification::with('worker:id,code,name', 'type')->whereHas('type', fn ($q) => $q->where('category', QualificationType::CATEGORY_NDT))->get()
                ->filter(fn (WorkerQualification $q) => NdtService::namesMethod($q->type?->code.' '.$q->type?->name, $ndtRequest->method))
                ->map(fn (WorkerQualification $q) => ['id' => $q->worker_id, 'name' => $q->worker?->name, 'code' => $q->worker?->code, 'status' => $q->status()])
                ->unique('id')->values(),
        ]);
    }

    public function destroy(NdtRequest $ndtRequest): RedirectResponse
    {
        $this->ndt->delete($ndtRequest);

        return to_route('admin.shipbuilding.projects.ndt.index', $ndtRequest->project_id)->with('success', __('NDT request :request withdrawn.', ['request' => $ndtRequest->request_no]));
    }

    public function storeResult(NdtResultRequest $request, NdtRequest $ndtRequest): RedirectResponse
    {
        $result = $this->ndt->recordResult($ndtRequest, $request->validated(), $request->user());
        $joint = WeldJoint::find($result->weld_joint_id);
        $extension = NdtRequest::where('extension_of_id', $ndtRequest->id)->latest('id')->first();

        return back()->with('success', $result->result === 'accepted'
            ? __(':method of :joint accepted.', ['method' => $ndtRequest->method, 'joint' => $joint?->joint_no])
            : __(':method of :joint rejected: the joint goes to repair and its package is blocked.', ['method' => $ndtRequest->method, 'joint' => $joint?->joint_no])
                .($extension && $extension->created_at->gt(now()->subMinute()) ? ' '.__('Extension request :request added.', ['request' => $extension->request_no]) : ''));
    }

    public function settings(NdtSettingsRequest $request, Project $project): RedirectResponse
    {
        $project->forceFill($request->validated())->save();

        return back()->with('success', __('NDT sampling rule of :project saved.', ['project' => $project->code]));
    }
}
