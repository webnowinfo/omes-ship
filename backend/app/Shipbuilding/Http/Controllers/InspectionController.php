<?php

namespace App\Shipbuilding\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Shipbuilding\Http\Requests\InspectionPostponeRequest;
use App\Shipbuilding\Http\Requests\InspectionRequestRequest;
use App\Shipbuilding\Http\Requests\InspectionSignRequest;
use App\Shipbuilding\Http\Requests\ProjectMemberRequest;
use App\Shipbuilding\Models\HullUnit;
use App\Shipbuilding\Models\InspectionRequest;
use App\Shipbuilding\Models\InspectionRequestParty;
use App\Shipbuilding\Models\ItpItem;
use App\Shipbuilding\Models\Project;
use App\Shipbuilding\Models\ProjectMember;
use App\Shipbuilding\Models\WorkPackage;
use App\Shipbuilding\Services\InspectionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/** A project's inspection requests: calling, postponing, signing off, and who the owner and class parties are. */
class InspectionController extends Controller
{
    public function __construct(private InspectionService $inspections) {}

    public function index(Project $project): Response
    {
        return Inertia::render('shipbuilding/projects/Inspections', [
            'project' => ProjectController::header($project),
            'requests' => self::requestRows(InspectionRequest::where('project_id', $project->id)),
            'items' => ItpItem::with('template:id,code,name,is_active')->whereHas('template', fn ($q) => $q->where('is_active', true))
                ->orderBy('itp_template_id')->orderBy('sort_order')->get()
                ->map(fn (ItpItem $i) => ['id' => $i->id, 'label' => "{$i->template->code} · {$i->activity} ({$i->code()})", 'notice_hours' => $i->notice_hours]),
            'units' => HullUnit::where('project_id', $project->id)->orderBy('code')->get(['id', 'code', 'name']),
            'packages' => WorkPackage::with('workOrder:id,order_no,description')->where('project_id', $project->id)->get()
                ->map(fn ($p) => ['id' => $p->id, 'label' => trim($p->workOrder?->order_no.' — '.$p->workOrder?->description)])->sortBy('label')->values(),
            'members' => ProjectMember::with('user:id,name,email')->where('project_id', $project->id)->get()
                ->map(fn ($m) => ['id' => $m->id, 'party' => $m->party, 'name' => $m->user?->name, 'email' => $m->user?->email]),
            'candidates' => User::role(array_values(ProjectMember::ROLES))->orderBy('name')->get(['id', 'name', 'email'])
                ->map(fn (User $u) => ['id' => $u->id, 'label' => "{$u->name} ({$u->email})", 'party' => $u->hasRole('Surveyor') ? 'class' : 'owner']),
            'firstTime' => $this->inspections->firstTimeAcceptance($project),
        ]);
    }

    public function store(InspectionRequestRequest $request, Project $project): RedirectResponse
    {
        $inspection = $this->inspections->create($project, $request->validated(), $request->user());

        return back()->with('success', __('Inspection :request called for :date.', ['request' => $inspection->request_no, 'date' => $inspection->requested_for->format('Y-m-d H:i')]));
    }

    public function confirm(InspectionRequest $inspectionRequest): RedirectResponse
    {
        $this->inspections->confirm($inspectionRequest);

        return back()->with('success', __('Inspection :request confirmed.', ['request' => $inspectionRequest->request_no]));
    }

    public function postpone(InspectionPostponeRequest $request, InspectionRequest $inspectionRequest): RedirectResponse
    {
        $this->inspections->postpone($inspectionRequest, Carbon::parse($request->validated('requested_for')));

        return back()->with('success', __('Inspection :request postponed.', ['request' => $inspectionRequest->request_no]));
    }

    public function cancel(InspectionRequest $inspectionRequest): RedirectResponse
    {
        $this->inspections->cancel($inspectionRequest);

        return back()->with('success', __('Inspection :request cancelled.', ['request' => $inspectionRequest->request_no]));
    }

    /** The yard signs yard QC — and, for a party that signs on paper, records its result on its behalf. */
    public function sign(InspectionSignRequest $request, InspectionRequest $inspectionRequest): RedirectResponse
    {
        $party = $request->validated('party');
        $this->inspections->sign($inspectionRequest, $party, $request->validated('result'), $request->validated('comments'), $request->user(), $party !== 'yard_qc');

        return back()->with('success', __(':party result of :request recorded.', ['party' => __(InspectionService::partyLabel($party)), 'request' => $inspectionRequest->request_no]));
    }

    public function storeMember(ProjectMemberRequest $request, Project $project): RedirectResponse
    {
        ProjectMember::create([...$request->validated(), 'project_id' => $project->id]);

        return back()->with('success', __('Member added. They see this project in the portal.'));
    }

    public function destroyMember(ProjectMember $projectMember): RedirectResponse
    {
        $projectMember->delete();

        return back()->with('success', __('Member removed.'));
    }

    /** Requests with their item and parties, newest call first. Shared with the portal. */
    public static function requestRows($query): array
    {
        return $query->with(['item.template:id,code', 'hullUnit:id,code', 'joint:id,joint_no', 'workPackage.workOrder:id,order_no', 'parties.signedBy:id,name', 'holdIssue:id,status'])
            ->orderByDesc('requested_for')->get()
            ->map(fn (InspectionRequest $r) => [
                ...$r->only(['id', 'request_no', 'status', 'location', 'notes']),
                'requested_for' => $r->requested_for?->format('Y-m-d H:i'),
                'item' => $r->item?->activity,
                'template' => $r->item?->template?->code,
                'reference' => $r->item?->reference,
                'acceptance_criteria' => $r->item?->acceptance_criteria,
                'scope' => collect([$r->hullUnit?->code, $r->joint?->joint_no, $r->workPackage?->workOrder?->order_no])->filter()->implode(' · '),
                'hold' => $r->hold_issue_id !== null,
                'hold_open' => $r->holdIssue && ! in_array($r->holdIssue->status, [\App\Models\Issue::STATUS_RESOLVED, \App\Models\Issue::STATUS_CLOSED], true),
                'parties' => $r->parties->sortBy(fn ($p) => array_search($p->party, ItpItem::PARTIES, true))->values()->map(fn (InspectionRequestParty $p) => [
                    'party' => $p->party, 'involvement' => $p->involvement, 'result' => $p->result, 'comments' => $p->comments,
                    'signed_by' => $p->signedBy?->name, 'signed_at' => $p->signed_at?->format('Y-m-d H:i'), 'on_behalf' => $p->signed_on_behalf,
                ]),
            ])->all();
    }
}
