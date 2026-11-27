<?php

namespace App\Shipbuilding\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Shipbuilding\Http\Requests\CompletionSignRequest;
use App\Shipbuilding\Models\Project;
use App\Shipbuilding\Models\ShipSystem;
use App\Shipbuilding\Models\SystemCompletion;
use App\Shipbuilding\Services\CompletionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The commissioning board: systems × completion stages, with the tests and
 * open punch items behind each, and the signatures — the yard's, and the
 * owner's (in the portal, or recorded here from paper).
 */
class CommissioningBoardController extends Controller
{
    public function __construct(private CompletionService $completion) {}

    public function index(Project $project): Response
    {
        $rows = $this->completion->board($project);
        $stages = SystemCompletion::STAGES;

        return Inertia::render('shipbuilding/projects/Commissioning', [
            'project' => ProjectController::header($project),
            'rows' => $rows,
            'stages' => $stages,
            'summary' => collect($stages)->mapWithKeys(fn ($s) => [$s => collect($rows)->filter(fn ($r) => in_array($r['stages'][$s]['state'], ['complete', 'covered'], true))->count()])
                ->put('systems', count($rows)),
        ]);
    }

    public function sign(CompletionSignRequest $request, ShipSystem $system): RedirectResponse
    {
        try {
            $this->completion->signYard($system, $request->validated('stage'), $request->user(), $request->validated('notes'));
        } catch (ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first());
        }

        return back()->with('success', __(':stage of :system signed by the yard; the owner countersigns next.', ['stage' => __(CompletionService::stageLabel($request->validated('stage'))), 'system' => $system->code]));
    }

    /** The yard records the owner's paper countersignature. */
    public function ownerSign(Request $request, SystemCompletion $systemCompletion): RedirectResponse
    {
        try {
            $this->completion->signOwner($systemCompletion, $request->user(), true);
        } catch (ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first());
        }

        return back()->with('success', __(':stage of :system is complete.', ['stage' => __(CompletionService::stageLabel($systemCompletion->stage)), 'system' => $systemCompletion->system?->code]));
    }

    public function withdraw(SystemCompletion $systemCompletion): RedirectResponse
    {
        try {
            $this->completion->withdraw($systemCompletion);
        } catch (ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first());
        }

        return back()->with('success', __('Signatures withdrawn.'));
    }
}
