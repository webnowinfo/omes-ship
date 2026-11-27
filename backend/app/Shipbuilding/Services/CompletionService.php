<?php

namespace App\Shipbuilding\Services;

use App\Models\User;
use App\Shipbuilding\Http\Controllers\OutfittingTreeController;
use App\Shipbuilding\Models\Equipment;
use App\Shipbuilding\Models\Project;
use App\Shipbuilding\Models\PunchItem;
use App\Shipbuilding\Models\ShipSystem;
use App\Shipbuilding\Models\SystemCompletion;
use App\Shipbuilding\Models\SystemTest;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * System completion (docs/shipbuilding §7.1): mechanical completion,
 * commissioned, handed over — in that order, each signed by the yard and
 * countersigned by the owner, and each covering the system's subsystems.
 *
 *   mechanical_completion  no open category-A punch items in the system
 *   commissioned           mechanically complete, and every test of the system
 *                          passed (or passed with punch) — a failed test that
 *                          was retested counts by its retest — at least one
 *   handed_over            commissioned
 *
 * A stage is "covered" when it is complete on the system or on a parent
 * system. When "commissioned" completes, the system's connected equipment
 * becomes commissioned.
 */
class CompletionService
{
    /** Why the yard can't sign `$stage` for the system yet. @return list<string> */
    public function problems(ShipSystem $system, string $stage): array
    {
        $ids = $system->subtreeIds();
        $problems = [];
        $previous = match ($stage) {
            'commissioned' => 'mechanical_completion',
            'handed_over' => 'commissioned',
            default => null,
        };
        if ($previous && ! $this->covered($system, $previous)) {
            $problems[] = __(':stage is not complete yet.', ['stage' => __(self::stageLabel($previous))]);
        }
        if ($stage === 'mechanical_completion') {
            $open = PunchItem::whereIn('system_id', $ids)->where('category', 'A')->whereIn('status', PunchItem::OPEN)->orderBy('punch_no')->pluck('punch_no');
            if ($open->isNotEmpty()) {
                $problems[] = __(':n open category-A punch item(s): :items.', ['n' => $open->count(), 'items' => $open->take(5)->implode(', ')]);
            }
        }
        if ($stage === 'commissioned') {
            $tests = $this->effectiveTests($ids);
            if ($tests->isEmpty()) {
                $problems[] = __('No test of the system yet.');
            }
            $notPassed = $tests->reject(fn (SystemTest $t) => $t->isPassed())->pluck('test_no');
            if ($notPassed->isNotEmpty()) {
                $problems[] = __(':n test(s) not passed: :tests.', ['n' => $notPassed->count(), 'tests' => $notPassed->take(5)->implode(', ')]);
            }
        }

        return $problems;
    }

    /** The tests that count: a failed test that was retested counts by its retest. */
    public function effectiveTests(array $systemIds): Collection
    {
        $tests = SystemTest::whereIn('system_id', $systemIds)->get();
        $retested = $tests->pluck('retest_of_id')->filter()->flip();

        return $tests->reject(fn (SystemTest $t) => isset($retested[$t->id]))->values();
    }

    public function completion(ShipSystem $system, string $stage): ?SystemCompletion
    {
        return SystemCompletion::where('system_id', $system->id)->where('stage', $stage)->first();
    }

    /** Complete on the system itself or on one of its parents. */
    public function covered(ShipSystem $system, string $stage): bool
    {
        $node = $system;
        for ($depth = 0; $node && $depth < 20; $depth++) {
            if ($this->completion($node, $stage)?->isComplete()) {
                return true;
            }
            $node = $node->parent_id ? ShipSystem::find($node->parent_id) : null;
        }

        return false;
    }

    public function signYard(ShipSystem $system, string $stage, User $by, ?string $notes = null): SystemCompletion
    {
        if ($existing = $this->completion($system, $stage)) {
            throw ValidationException::withMessages(['stage' => __(':stage of :system is already signed by the yard.', ['stage' => __(self::stageLabel($stage)), 'system' => $system->code])]);
        }
        if ($problems = $this->problems($system, $stage)) {
            throw ValidationException::withMessages(['stage' => __(':stage of :system can\'t be signed: :problems', ['stage' => __(self::stageLabel($stage)), 'system' => $system->code, 'problems' => implode(' ', $problems)])]);
        }
        $completion = SystemCompletion::create(['system_id' => $system->id, 'stage' => $stage, 'notes' => filled($notes) ? $notes : null]);
        $completion->forceFill(['signed_yard_by_id' => $by->id, 'signed_at' => now()])->save();

        return $completion;
    }

    /** The owner countersigns — in the portal, or the yard records the owner's paper signature. */
    public function signOwner(SystemCompletion $completion, User $by, bool $onBehalf = false): SystemCompletion
    {
        if ($completion->owner_signed_at) {
            throw ValidationException::withMessages(['stage' => __('The owner has already signed.')]);
        }
        $completion->forceFill(['signed_owner_by_id' => $by->id, 'owner_signed_at' => now(), 'owner_on_behalf' => $onBehalf])->save();
        if ($completion->stage === 'commissioned') {
            Equipment::whereIn('system_id', $completion->system->subtreeIds())->where('status', 'connected')->get()
                ->each(fn (Equipment $e) => $e->forceFill(['status' => 'commissioned'])->save());
        }

        return $completion;
    }

    /** Withdraw the signatures of a stage — not while a later stage of the system, or of a subsystem relying on it, is signed. */
    public function withdraw(SystemCompletion $completion): void
    {
        $later = array_slice(SystemCompletion::STAGES, array_search($completion->stage, SystemCompletion::STAGES, true) + 1);
        if (SystemCompletion::whereIn('system_id', $completion->system->subtreeIds())->whereIn('stage', $later)->exists()) {
            throw ValidationException::withMessages(['stage' => __('Withdraw the later stage first.')]);
        }
        $completion->delete();
    }

    /**
     * The commissioning board: every system (tree order) with its tests, open
     * punch items and, per stage, where it stands.
     */
    public function board(Project $project): array
    {
        $systems = ShipSystem::where('project_id', $project->id)->get();
        $completions = SystemCompletion::with(['yardSigner:id,name', 'ownerSigner:id,name'])->whereIn('system_id', $systems->pluck('id'))->get()->groupBy('system_id');
        $punch = PunchItem::where('project_id', $project->id)->whereIn('status', PunchItem::OPEN)->get(['system_id', 'category']);

        return OutfittingTreeController::flatten($systems, function (ShipSystem $s) use ($completions, $punch) {
            $ids = $s->subtreeIds();
            $tests = $this->effectiveTests($ids);
            $open = $punch->whereIn('system_id', $ids);
            $stages = [];
            foreach (SystemCompletion::STAGES as $stage) {
                /** @var SystemCompletion|null $c */
                $c = ($completions[$s->id] ?? collect())->firstWhere('stage', $stage);
                $covered = ! $c?->isComplete() && $this->covered($s, $stage);
                $stages[$stage] = [
                    'id' => $c?->id,
                    'state' => match (true) {
                        (bool) $c?->isComplete() => 'complete',
                        $c !== null => 'yard_signed',
                        $covered => 'covered',
                        default => ($this->problems($s, $stage) === [] ? 'can_sign' : 'blocked'),
                    },
                    'problems' => $c || $covered ? [] : $this->problems($s, $stage),
                    'yard' => $c?->yardSigner?->name, 'yard_at' => $c?->signed_at?->toDateString(),
                    'owner' => $c?->ownerSigner?->name, 'owner_at' => $c?->owner_signed_at?->toDateString(), 'on_behalf' => (bool) $c?->owner_on_behalf,
                ];
            }

            return [
                'id' => $s->id, 'code' => $s->code, 'name' => $s->name, 'commissioning_order' => $s->commissioning_order, 'parent_id' => $s->parent_id,
                'tests_passed' => $tests->filter(fn (SystemTest $t) => $t->isPassed())->count(), 'tests_total' => $tests->count(),
                'punch_a' => $open->where('category', 'A')->count(), 'punch_b' => $open->where('category', 'B')->count(), 'punch_c' => $open->where('category', 'C')->count(),
                'stages' => $stages,
            ];
        });
    }

    public static function stageLabel(string $stage): string
    {
        return ['mechanical_completion' => 'Mechanical completion', 'commissioned' => 'Commissioned', 'handed_over' => 'Handed over'][$stage] ?? $stage;
    }
}
