<?php

namespace App\Shipbuilding\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Shipbuilding\Http\Requests\InspectionSignRequest;
use App\Shipbuilding\Http\Requests\PunchItemRequest;
use App\Shipbuilding\Http\Requests\PunchStepRequest;
use App\Shipbuilding\Models\Drawing;
use App\Shipbuilding\Models\InspectionRequest;
use App\Shipbuilding\Models\Project;
use App\Shipbuilding\Models\ProjectMember;
use App\Shipbuilding\Models\PunchItem;
use App\Shipbuilding\Models\ShipSystem;
use App\Shipbuilding\Models\SystemCompletion;
use App\Shipbuilding\Services\CompletionService;
use App\Shipbuilding\Services\InspectionService;
use App\Shipbuilding\Services\PunchService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The portal of class surveyors and owner representatives: the projects
 * they are members of, the inspections called there (signing their own
 * party), and the released drawings. Read-only otherwise.
 */
class PortalController extends Controller
{
    public function __construct(private InspectionService $inspections) {}

    public function index(Request $request): Response
    {
        $memberships = ProjectMember::with('project.vessel')->where('user_id', $request->user()->id)->get();

        return Inertia::render('shipbuilding/portal/Index', [
            'projects' => $memberships->filter(fn ($m) => $m->project)->map(fn ($m) => [
                'id' => $m->project->id, 'code' => $m->project->code, 'name' => $m->project->name, 'vessel' => $m->project->vessel?->displayName(),
                'party' => $m->party,
                'open' => InspectionRequest::where('project_id', $m->project_id)->whereIn('status', ['requested', 'confirmed', 'postponed'])
                    ->whereHas('parties', fn ($q) => $q->where('party', $m->party)->whereNull('result'))->count(),
            ])->values(),
        ]);
    }

    public function project(Request $request, Project $project): Response
    {
        $party = ProjectMember::where('project_id', $project->id)->where('user_id', $request->user()->id)->value('party');

        return Inertia::render('shipbuilding/portal/Project', [
            'project' => ['id' => $project->id, 'code' => $project->code, 'name' => $project->name, 'vessel' => $project->vessel?->displayName()],
            'party' => $party,
            'requests' => InspectionController::requestRows(InspectionRequest::where('project_id', $project->id)
                ->whereNot('status', 'cancelled')->whereHas('parties', fn ($q) => $q->where('party', $party))),
            'drawings' => Drawing::with('hullUnit:id,code')->where('project_id', $project->id)->where('status', 'released')->orderBy('drawing_no')->get()
                ->map(fn (Drawing $d) => [...$d->only(['id', 'drawing_no', 'revision', 'title']), 'unit' => $d->hullUnit?->code, 'released_at' => $d->released_at?->toDateString(), 'has_file' => $d->attachment_id !== null]),
            // Phase 5a: the punch items this party raised, still open or closed in the last 30 days.
            'punch' => PunchItem::with('system:id,code')->where('project_id', $project->id)->where('raised_by_party', $party)
                ->where(fn ($q) => $q->whereIn('status', PunchItem::OPEN)->orWhere('closed_at', '>=', now()->subDays(30)))
                ->orderByRaw("CASE WHEN status = 'cleared' THEN 0 WHEN status = 'open' THEN 1 ELSE 2 END")->orderBy('punch_no')->get()
                ->map(fn (PunchItem $p) => [...$p->only(['id', 'punch_no', 'category', 'description', 'location', 'status', 'clearance_note']), 'system' => $p->system?->code]),
            'systems' => ShipSystem::where('project_id', $project->id)->orderBy('code')->get(['id', 'code', 'name']),
            // Phase 5b, owner only: completions to countersign, and category-C items to agree to leave open.
            'completions' => $party === 'owner' ? SystemCompletion::with(['system:id,code,name', 'yardSigner:id,name'])
                ->whereHas('system', fn ($q) => $q->where('project_id', $project->id))->whereNotNull('signed_at')->whereNull('owner_signed_at')->get()
                ->map(fn (SystemCompletion $c) => ['id' => $c->id, 'stage' => $c->stage, 'system' => $c->system ? "{$c->system->code} {$c->system->name}" : null, 'yard' => $c->yardSigner?->name, 'signed_at' => $c->signed_at?->toDateString(), 'notes' => $c->notes])
                ->values() : [],
            'openC' => $party === 'owner' ? PunchItem::where('project_id', $project->id)->where('category', 'C')->whereIn('status', PunchItem::OPEN)->whereNull('owner_agreed_at')->orderBy('punch_no')->get()
                ->map(fn (PunchItem $p) => $p->only(['id', 'punch_no', 'description', 'location', 'status'])) : [],
        ]);
    }

    /** The owner countersigns a completion stage the yard has signed. */
    public function signCompletion(Request $request, Project $project, SystemCompletion $systemCompletion, CompletionService $completion): RedirectResponse
    {
        abort_unless($systemCompletion->system?->project_id === $project->id, 404);
        abort_unless(ProjectMember::where('project_id', $project->id)->where('user_id', $request->user()->id)->value('party') === 'owner', 403);
        try {
            $completion->signOwner($systemCompletion, $request->user());
        } catch (ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first());
        }

        return back()->with('success', __(':stage of :system is complete.', ['stage' => __(CompletionService::stageLabel($systemCompletion->stage)), 'system' => $systemCompletion->system?->code]));
    }

    /** A member raises a punch item in the name of their own party. */
    public function raisePunch(PunchItemRequest $request, Project $project, PunchService $punch): RedirectResponse
    {
        $party = ProjectMember::where('project_id', $project->id)->where('user_id', $request->user()->id)->value('party');
        abort_unless(in_array($party, ['owner', 'class'], true), 403);
        $data = collect($request->validated())->only(['system_id', 'category', 'description', 'location'])->all();
        $item = $punch->raise($project, [...$data, 'raised_by_party' => $party], $request->user());

        return back()->with('success', __('Punch item :punch raised.', ['punch' => $item->punch_no]));
    }

    /** The raising party verifies a cleared punch item, or sends it back. */
    public function punchStep(PunchStepRequest $request, Project $project, PunchItem $punchItem, PunchService $punch): RedirectResponse
    {
        abort_unless($punchItem->project_id === $project->id, 404);
        $party = ProjectMember::where('project_id', $project->id)->where('user_id', $request->user()->id)->value('party');
        $step = $request->validated('step');
        abort_unless(in_array($step, ['verify', 'reject'], true) || ($step === 'agree' && $party === 'owner'), 403);
        try {
            match ($step) {
                'verify' => $punch->verify($punchItem, $request->user(), $party),
                'reject' => $punch->reject($punchItem, $request->validated('note'), $party),
                'agree' => $punch->ownerAgree($punchItem, $request->user()),
            };
        } catch (ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first());
        }

        if ($step === 'agree') {
            return back()->with('success', __('Owner agreement recorded: :punch may stay open at delivery.', ['punch' => $punchItem->punch_no]));
        }

        return back()->with('success', $punchItem->status === 'verified' ? __('Punch item :punch verified.', ['punch' => $punchItem->punch_no]) : __('Punch item :punch sent back to the yard.', ['punch' => $punchItem->punch_no]));
    }

    /** A member signs their own party's result — never another party's. */
    public function sign(InspectionSignRequest $request, Project $project, InspectionRequest $inspectionRequest): RedirectResponse
    {
        abort_unless($inspectionRequest->project_id === $project->id, 404);
        $party = $request->validated('party');
        abort_unless($this->inspections->canSign($request->user(), $inspectionRequest, $party) && $party !== 'yard_qc', 403);

        $this->inspections->sign($inspectionRequest, $party, $request->validated('result'), $request->validated('comments'), $request->user());

        return back()->with('success', __('Your result of :request is signed.', ['request' => $inspectionRequest->request_no]));
    }

    public function drawing(Project $project, Drawing $drawing): StreamedResponse
    {
        abort_unless($drawing->project_id === $project->id && $drawing->status === 'released', 404);
        $file = $drawing->file;
        abort_if($file === null || ! Storage::exists($file->storage_path), 404);

        return Storage::download($file->storage_path, $file->original_name, ['Content-Type' => $file->mime_type ?? 'application/octet-stream']);
    }
}
