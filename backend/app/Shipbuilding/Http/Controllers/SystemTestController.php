<?php

namespace App\Shipbuilding\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Shipbuilding\Http\Requests\SystemTestRequest;
use App\Shipbuilding\Http\Requests\SystemTestStepRequest;
use App\Shipbuilding\Http\Requests\TestResultRequest;
use App\Shipbuilding\Models\Project;
use App\Shipbuilding\Models\PunchItem;
use App\Shipbuilding\Models\ShipSystem;
use App\Shipbuilding\Models\SystemTest;
use App\Shipbuilding\Models\TestProcedure;
use App\Shipbuilding\Models\TestResult;
use App\Shipbuilding\Services\CommissioningService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** A project's system tests, and the test execution page. */
class SystemTestController extends Controller
{
    public function __construct(private CommissioningService $commissioning) {}

    public function index(Project $project): Response
    {
        $tests = SystemTest::with(['system:id,code,name'])->withCount(['results', 'results as recorded_count' => fn ($q) => $q->whereNotNull('is_passed')])
            ->where('project_id', $project->id)->get()
            ->sortBy(fn (SystemTest $t) => [$t->system?->code, $t->test_no])->values();
        $readiness = [];

        return Inertia::render('shipbuilding/projects/Tests', [
            'project' => ProjectController::header($project),
            'rows' => $tests->map(function (SystemTest $t) use (&$readiness) {
                $missing = $t->status === 'planned'
                    ? ($readiness[$t->system_id] ??= count($this->commissioning->readiness($t->system)))
                    : null;

                return [
                    ...$t->only(['id', 'test_no', 'system_id', 'procedure_code', 'procedure_revision', 'title', 'stage', 'status']),
                    'system' => $t->system ? "{$t->system->code} {$t->system->name}" : null,
                    'planned_at' => $t->planned_at?->format('Y-m-d H:i'),
                    'finished_at' => $t->finished_at?->toDateString(),
                    'progress' => "{$t->recorded_count} / {$t->results_count}",
                    'missing' => $missing,
                ];
            }),
            'systems' => ShipSystem::where('project_id', $project->id)->orderBy('code')->get(['id', 'code', 'name']),
            'procedures' => TestProcedure::where('is_active', true)->withCount('items')->orderBy('code')->get(['id', 'code', 'revision', 'title', 'stage', 'system_kind']),
            'stages' => TestProcedure::STAGES,
            'statuses' => SystemTest::STATUSES,
        ]);
    }

    public function store(SystemTestRequest $request, Project $project): RedirectResponse
    {
        try {
            $test = $this->commissioning->create($project, ShipSystem::findOrFail($request->validated('system_id')), TestProcedure::findOrFail($request->validated('test_procedure_id')), $request->validated('planned_at'));
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return back()->with('success', __('Test :test planned.', ['test' => $test->test_no]));
    }

    public function show(SystemTest $systemTest): Response
    {
        $test = $systemTest->load(['system', 'results.recordedBy:id,name', 'inspection.parties.signedBy:id,name', 'retestOf:id,test_no', 'finishedBy:id,name', 'procedure.itpItem']);

        return Inertia::render('shipbuilding/tests/Show', [
            'project' => ProjectController::header(Project::findOrFail($test->project_id)),
            'test' => [
                ...$test->only(['id', 'test_no', 'system_id', 'procedure_code', 'procedure_revision', 'title', 'stage', 'status', 'result_note', 'test_procedure_id']),
                'system' => $test->system ? ['id' => $test->system->id, 'code' => $test->system->code, 'name' => $test->system->name] : null,
                'planned_at' => $test->planned_at?->format('Y-m-d H:i'),
                'started_at' => $test->started_at?->format('Y-m-d H:i'),
                'finished_at' => $test->finished_at?->format('Y-m-d H:i'),
                'finished_by' => $test->finishedBy?->name,
                'retest_of' => $test->retestOf?->only(['id', 'test_no']),
                'retested_by' => SystemTest::where('retest_of_id', $test->id)->first(['id', 'test_no']),
                'can_call_witnesses' => $test->procedure?->itp_item_id !== null,
            ],
            'results' => $test->results->map(fn (TestResult $r) => [
                ...$r->only(['id', 'sort_order', 'description', 'acceptance_criteria', 'value_type', 'unit', 'witness_owner', 'witness_class', 'value', 'is_passed', 'comment']),
                'limits' => $r->limits(),
                'recorded_by' => $r->recordedBy?->name,
                'recorded_at' => $r->recorded_at?->format('Y-m-d H:i'),
            ]),
            'readiness' => $test->status === 'planned' ? $this->commissioning->readiness($test->system) : [],
            'finishProblem' => $test->status === 'in_progress' ? $this->commissioning->finishProblem($test) : null,
            'witnesses' => $test->inspection ? [
                'id' => $test->inspection->id, 'request_no' => $test->inspection->request_no, 'status' => $test->inspection->status,
                'requested_for' => $test->inspection->requested_for?->format('Y-m-d H:i'),
                'parties' => $test->inspection->parties->map(fn ($p) => ['party' => $p->party, 'involvement' => $p->involvement, 'result' => $p->result, 'by' => $p->signedBy?->name, 'comments' => $p->comments])->values(),
            ] : null,
            'punch' => PunchItem::where('test_id', $test->id)->orderBy('punch_no')->get()
                ->map(fn (PunchItem $p) => $p->only(['id', 'punch_no', 'category', 'description', 'status'])),
        ]);
    }

    public function destroy(SystemTest $systemTest): RedirectResponse
    {
        if (! in_array($systemTest->status, ['planned', 'ready'], true)) {
            return back()->with('error', __('Test :test has started and stays on record.', ['test' => $systemTest->test_no]));
        }
        $systemTest->delete();

        return to_route('admin.shipbuilding.projects.tests.index', $systemTest->project_id)->with('success', __('Test :test deleted.', ['test' => $systemTest->test_no]));
    }

    public function step(SystemTestStepRequest $request, SystemTest $systemTest): RedirectResponse
    {
        try {
            $message = match ($request->validated('step')) {
                'ready' => tap(__('Test :test is ready.', ['test' => $systemTest->test_no]), fn () => $this->commissioning->markReady($systemTest)),
                'start' => tap(__('Test :test started.', ['test' => $systemTest->test_no]), fn () => $this->commissioning->start($systemTest)),
                'witnesses' => __('Witnesses called: inspection :no.', ['no' => $this->commissioning->callWitnesses($systemTest, $request->user())->request_no]),
                'finish' => __('Test :test finished: :status.', ['test' => $systemTest->test_no, 'status' => mb_strtolower(__(self::statusLabel($this->commissioning->finish($systemTest, $request->validated('note'), $request->user())->status)))]),
                'retest' => null,
            };
            if ($request->validated('step') === 'retest') {
                $retest = $this->commissioning->retest($systemTest);

                return to_route('admin.shipbuilding.tests.show', $retest)->with('success', __('Retest :test planned.', ['test' => $retest->test_no]));
            }
        } catch (ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first());
        }

        return back()->with('success', $message);
    }

    /** One result, entered on the tablet; answers with the stored value and verdict. */
    public function record(TestResultRequest $request, TestResult $testResult): JsonResponse
    {
        $data = $request->validated();
        $result = $this->commissioning->record($testResult, $data['value'] ?? null, array_key_exists('passed', $data) && $data['passed'] !== null ? (bool) $data['passed'] : null, $data['comment'] ?? null, $request->user());

        return response()->json([
            'message' => $result->is_passed ? __('Recorded: pass.') : __('Recorded: fail.'),
            'data' => [...$result->only(['id', 'value', 'is_passed', 'comment']), 'recorded_by' => $request->user()->name, 'recorded_at' => $result->recorded_at?->format('Y-m-d H:i')],
            'finishProblem' => $this->commissioning->finishProblem($result->test->fresh()),
        ]);
    }

    public static function statusLabel(string $status): string
    {
        return [
            'planned' => 'Planned', 'ready' => 'Ready', 'in_progress' => 'In progress', 'passed' => 'Passed',
            'passed_with_punch' => 'Passed with punch', 'failed' => 'Failed',
        ][$status] ?? $status;
    }
}
