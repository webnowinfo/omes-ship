<?php

namespace App\Shipbuilding\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Shipbuilding\Http\Requests\TrialCampaignRequest;
use App\Shipbuilding\Http\Requests\TrialTestRequest;
use App\Shipbuilding\Models\Project;
use App\Shipbuilding\Models\ShipSystem;
use App\Shipbuilding\Models\SystemTest;
use App\Shipbuilding\Models\TestProcedure;
use App\Shipbuilding\Models\TrialCampaign;
use App\Shipbuilding\Services\CommissioningService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Dock trial and sea trials: the campaigns and their trial items, run as system tests. */
class TrialController extends Controller
{
    public function __construct(private CommissioningService $commissioning) {}

    public function index(Project $project): Response
    {
        return Inertia::render('shipbuilding/projects/Trials', [
            'project' => ProjectController::header($project),
            'campaigns' => TrialCampaign::where('project_id', $project->id)->orderBy('planned_start')->get()->map(fn (TrialCampaign $c) => [
                ...$c->only(['id', 'kind', 'name', 'notes']),
                'planned_start' => $c->planned_start?->toDateString(), 'planned_end' => $c->planned_end?->toDateString(),
                'actual_start' => $c->actual_start?->format('Y-m-d H:i'), 'actual_end' => $c->actual_end?->format('Y-m-d H:i'),
                'status' => $c->status(),
                'tests' => SystemTest::with('system:id,code')->where('campaign_id', $c->id)->orderBy('test_no')->get()->map(fn (SystemTest $t) => [
                    ...$t->only(['id', 'test_no', 'title', 'status', 'retest_of_id']), 'system' => $t->system?->code,
                    'planned_at' => $t->planned_at?->format('Y-m-d H:i'), 'finished_at' => $t->finished_at?->toDateString(),
                ]),
            ]),
            'systems' => ShipSystem::where('project_id', $project->id)->orderBy('code')->get(['id', 'code', 'name']),
            'procedures' => TestProcedure::where('is_active', true)->whereIn('stage', ['dock_trial', 'sea_trial', 'inclining'])->orderBy('code')->get(['id', 'code', 'revision', 'title', 'stage']),
            'stagesByKind' => ['dock' => TrialTestRequest::stagesFor('dock'), 'sea' => TrialTestRequest::stagesFor('sea')],
        ]);
    }

    public function store(TrialCampaignRequest $request, Project $project): RedirectResponse
    {
        $campaign = TrialCampaign::create([...$request->validated(), 'project_id' => $project->id]);

        return back()->with('success', __('Campaign :name created.', ['name' => $campaign->name]));
    }

    public function update(TrialCampaignRequest $request, TrialCampaign $trialCampaign): RedirectResponse
    {
        $trialCampaign->update($request->validated());

        return back()->with('success', __('Campaign :name updated.', ['name' => $trialCampaign->name]));
    }

    public function destroy(TrialCampaign $trialCampaign): RedirectResponse
    {
        if ($trialCampaign->tests()->whereNotIn('status', ['planned', 'ready'])->exists()) {
            return back()->with('error', __('Campaign :name has trial items under way or done and stays on record.', ['name' => $trialCampaign->name]));
        }
        $trialCampaign->tests()->get()->each->delete();
        $trialCampaign->delete();

        return back()->with('success', __('Campaign :name deleted.', ['name' => $trialCampaign->name]));
    }

    /** Add a trial item: a trial procedure on a system, in this campaign. */
    public function storeTest(TrialTestRequest $request, TrialCampaign $trialCampaign): RedirectResponse
    {
        try {
            $test = $this->commissioning->create(
                $trialCampaign->project, ShipSystem::findOrFail($request->validated('system_id')), TestProcedure::findOrFail($request->validated('test_procedure_id')),
                $request->validated('planned_at'), null, $trialCampaign->id,
            );
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return back()->with('success', __('Trial item :test added to :name.', ['test' => $test->test_no, 'name' => $trialCampaign->name]));
    }
}
