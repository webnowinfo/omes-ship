<?php

namespace App\Shipbuilding\Services;

use App\Models\User;
use App\Shipbuilding\Models\Cable;
use App\Shipbuilding\Models\Equipment;
use App\Shipbuilding\Models\InspectionRequest;
use App\Shipbuilding\Models\PipeSpool;
use App\Shipbuilding\Models\Project;
use App\Shipbuilding\Models\PunchItem;
use App\Shipbuilding\Models\ShipSystem;
use App\Shipbuilding\Models\SystemTest;
use App\Shipbuilding\Models\TestProcedure;
use App\Shipbuilding\Models\TestProcedureItem;
use App\Shipbuilding\Models\TestResult;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * System tests (docs/shipbuilding §7.1).
 *
 * Readiness rule — a test moves to `ready` only when its system (with its
 * subsystems) has no open category-A punch items, every spool is pressure
 * tested or beyond, every cable insulation tested or beyond, and every piece
 * of equipment connected or beyond. `readiness()` lists exactly what is
 * still missing.
 *
 * Results are entered while the test is in progress: a yes/no passes on
 * "yes", a number within its limits, a text when the tester says so.
 * Finishing needs every result, and — when witnesses were called through the
 * procedure's ITP item — the inspection signed by every called party:
 *
 *   any item failed or any witness rejected      failed
 *   open punch items raised on this test         passed_with_punch
 *   otherwise                                    passed
 *
 * A passed test marks the system's installed spools system tested.
 */
class CommissioningService
{
    public function __construct(private InspectionService $inspections) {}

    public function create(Project $project, ShipSystem $system, TestProcedure $procedure, ?string $plannedAt, ?SystemTest $retestOf = null, ?int $campaignId = null): SystemTest
    {
        if ($system->project_id !== $project->id) {
            throw ValidationException::withMessages(['system_id' => __('The system belongs to another project.')]);
        }
        if (! $procedure->items()->exists()) {
            throw ValidationException::withMessages(['test_procedure_id' => __('Procedure :code has no items yet.', ['code' => $procedure->label()])]);
        }

        return DB::transaction(function () use ($project, $system, $procedure, $plannedAt, $retestOf, $campaignId) {
            $test = SystemTest::create([
                'project_id' => $project->id, 'test_no' => $this->nextNumber($project), 'system_id' => $system->id,
                'test_procedure_id' => $procedure->id, 'procedure_code' => $procedure->code, 'procedure_revision' => $procedure->revision,
                'title' => $procedure->title, 'stage' => $procedure->stage, 'planned_at' => $plannedAt ? Carbon::parse($plannedAt) : null,
                'retest_of_id' => $retestOf?->id, 'campaign_id' => $campaignId ?? $retestOf?->campaign_id,
            ]);
            foreach ($procedure->items as $item) {
                TestResult::create(['test_id' => $test->id, ...$item->only(TestProcedureItem::FROZEN)]);
            }

            return $test;
        });
    }

    /** The next free number of the project: T-0001, T-0002, … */
    public function nextNumber(Project $project): string
    {
        $last = SystemTest::withTrashed()->where('project_id', $project->id)->where('test_no', 'like', 'T-%')->pluck('test_no')
            ->map(fn ($n) => (int) substr($n, 2))->max() ?? 0;

        return sprintf('T-%04d', $last + 1);
    }

    /**
     * What still stands between the system and its test.
     *
     * @return list<array{kind: string, label: string, status: string, id: int}>
     */
    public function readiness(ShipSystem $system): array
    {
        $ids = $system->subtreeIds();
        $missing = [];
        foreach (PunchItem::whereIn('system_id', $ids)->where('category', 'A')->whereIn('status', PunchItem::OPEN)->orderBy('punch_no')->get() as $p) {
            $missing[] = ['kind' => 'punch', 'id' => $p->id, 'label' => "{$p->punch_no} {$p->description}", 'status' => $p->status];
        }
        foreach (PipeSpool::whereIn('system_id', $ids)->orderBy('spool_no')->get() as $s) {
            if (! $s->atLeast('pressure_tested')) {
                $missing[] = ['kind' => 'spool', 'id' => $s->id, 'label' => $s->spool_no, 'status' => $s->status];
            }
        }
        foreach (Cable::whereIn('system_id', $ids)->orderBy('cable_no')->get() as $c) {
            if (! $c->atLeast('insulation_tested')) {
                $missing[] = ['kind' => 'cable', 'id' => $c->id, 'label' => $c->cable_no, 'status' => $c->status];
            }
        }
        $connected = array_search('connected', Equipment::STATUSES, true);
        foreach (Equipment::whereIn('system_id', $ids)->orderBy('tag_no')->get() as $e) {
            if (array_search($e->status, Equipment::STATUSES, true) < $connected) {
                $missing[] = ['kind' => 'equipment', 'id' => $e->id, 'label' => $e->tag_no, 'status' => $e->status];
            }
        }

        return $missing;
    }

    public function markReady(SystemTest $test): void
    {
        $this->assertStatus($test, ['planned'], __('Only a planned test can be made ready.'));
        $missing = $this->readiness($test->system);
        if ($missing !== []) {
            throw ValidationException::withMessages(['status' => __('Test :test is not ready: :n item(s) outstanding (:first…).', [
                'test' => $test->test_no, 'n' => count($missing), 'first' => collect($missing)->take(3)->pluck('label')->implode(', '),
            ])]);
        }
        $test->forceFill(['status' => 'ready'])->save();
    }

    public function start(SystemTest $test): void
    {
        $this->assertStatus($test, ['ready'], __('Make the test ready before starting it.'));
        $test->forceFill(['status' => 'in_progress', 'started_at' => now()])->save();
    }

    /** Record one result; whether it passes follows from its kind. */
    public function record(TestResult $result, mixed $value, ?bool $passed, ?string $comment, User $by): TestResult
    {
        $this->assertStatus($result->test, ['in_progress'], __('Results are recorded while the test is in progress.'));
        [$stored, $isPassed] = match ($result->value_type) {
            'boolean' => $this->booleanResult($value),
            'number' => $this->numberResult($result, $value),
            default => [filled($value) ? (string) $value : null, $passed ?? filled($value)],
        };
        if ($stored === null) {
            throw ValidationException::withMessages(['value' => __('Enter the result.')]);
        }
        $result->forceFill([
            'value' => $stored, 'is_passed' => $isPassed, 'comment' => filled($comment) ? $comment : null,
            'recorded_by_id' => $by->id, 'recorded_at' => now(),
        ])->save();

        return $result;
    }

    /** Ask the procedure's witnesses (its ITP item's parties) to the test. */
    public function callWitnesses(SystemTest $test, User $by): InspectionRequest
    {
        if ($test->isFinished()) {
            throw ValidationException::withMessages(['status' => __('Test :test is already finished.', ['test' => $test->test_no])]);
        }
        if ($test->inspection_request_id && $test->inspection?->status !== 'cancelled') {
            throw ValidationException::withMessages(['status' => __('Witnesses are already called for test :test.', ['test' => $test->test_no])]);
        }
        $item = $test->procedure?->itpItem ?? throw ValidationException::withMessages(['status' => __('Procedure :code names no ITP item, so no witnesses are called.', ['code' => "{$test->procedure_code} rev {$test->procedure_revision}"])]);
        $earliest = now()->addHours((int) $item->notice_hours)->addMinute();
        $for = $test->planned_at && $test->planned_at->gt($earliest) ? $test->planned_at : $earliest;

        $request = $this->inspections->create($test->project, [
            'itp_item_id' => $item->id, 'system_id' => $test->system_id, 'requested_for' => $for->toDateTimeString(),
            'location' => $test->system?->code, 'notes' => __('Witnessing test :test, :title (:procedure).', ['test' => $test->test_no, 'title' => $test->title, 'procedure' => "{$test->procedure_code} rev {$test->procedure_revision}"]),
        ], $by);
        $test->forceFill(['inspection_request_id' => $request->id])->save();

        return $request;
    }

    /** Why the test can't be finished yet; null when it can. */
    public function finishProblem(SystemTest $test): ?string
    {
        if ($test->status !== 'in_progress') {
            return __('Only a test in progress can be finished.');
        }
        $open = $test->results()->whereNull('is_passed')->count();
        if ($open > 0) {
            return __(':n result(s) still to record.', ['n' => $open]);
        }
        $request = $test->inspection;
        if ($request && $request->status !== 'cancelled' && $request->parties()->whereNull('result')->exists()) {
            return __('The witnesses have not all signed inspection :no yet.', ['no' => $request->request_no]);
        }

        return null;
    }

    public function finish(SystemTest $test, ?string $note, User $by): SystemTest
    {
        if ($problem = $this->finishProblem($test)) {
            throw ValidationException::withMessages(['status' => $problem]);
        }
        $failed = $test->results()->where('is_passed', false)->exists()
            || ($test->inspection && $test->inspection->status !== 'cancelled' && $test->inspection->parties()->where('result', 'rejected')->exists());
        $status = match (true) {
            $failed => 'failed',
            $test->punchItems()->whereIn('status', PunchItem::OPEN)->exists() => 'passed_with_punch',
            default => 'passed',
        };

        DB::transaction(function () use ($test, $status, $note, $by) {
            $test->forceFill(['status' => $status, 'finished_at' => now(), 'finished_by_id' => $by->id, 'result_note' => filled($note) ? $note : null])->save();
            if ($test->isPassed()) {
                PipeSpool::whereIn('system_id', $test->system->subtreeIds())->where('status', 'installed')->get()
                    ->each(fn (PipeSpool $s) => $s->forceFill(['status' => 'system_tested'])->save());
            }
        });

        return $test;
    }

    /** A failed test is run again as a new test from the procedure's current revision. */
    public function retest(SystemTest $test): SystemTest
    {
        $this->assertStatus($test, ['failed'], __('Only a failed test is repeated.'));
        $procedure = TestProcedure::where('code', $test->procedure_code)->where('is_active', true)->orderByDesc('revision')->get()
            ->sortByDesc('revision', SORT_NATURAL)->first() ?? $test->procedure;

        return $this->create($test->project, $test->system, $procedure, now()->addDay()->toDateTimeString(), $test);
    }

    /** @return array{0: ?string, 1: bool} */
    private function booleanResult(mixed $value): array
    {
        if ($value === null || $value === '') {
            return [null, false];
        }
        $yes = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        if ($yes === null) {
            throw ValidationException::withMessages(['value' => __('Answer yes or no.')]);
        }

        return [$yes ? 'yes' : 'no', $yes];
    }

    /** @return array{0: ?string, 1: bool} */
    private function numberResult(TestResult $result, mixed $value): array
    {
        if ($value === null || $value === '') {
            return [null, false];
        }
        if (! is_numeric($value)) {
            throw ValidationException::withMessages(['value' => __('Enter a number.')]);
        }
        $v = (float) $value;
        $ok = ($result->min === null || $v >= (float) $result->min) && ($result->max === null || $v <= (float) $result->max);

        return [rtrim(rtrim(number_format($v, 4, '.', ''), '0'), '.'), $ok];
    }

    private function assertStatus(SystemTest $test, array $allowed, string $message): void
    {
        if (! in_array($test->status, $allowed, true)) {
            throw ValidationException::withMessages(['status' => $message]);
        }
    }
}
