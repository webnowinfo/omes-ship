<?php

namespace App\Shipbuilding\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Shipbuilding\Http\Requests\InspectionSignRequest;
use App\Shipbuilding\Models\Drawing;
use App\Shipbuilding\Models\InspectionRequest;
use App\Shipbuilding\Models\Project;
use App\Shipbuilding\Models\ProjectMember;
use App\Shipbuilding\Services\InspectionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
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
        ]);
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
