<?php

namespace App\Shipbuilding\Services;

use App\Shipbuilding\Models\HullUnit;
use App\Shipbuilding\Models\Project;
use App\Shipbuilding\Models\WorkPackage;
use App\Shipbuilding\Models\WpDependency;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The erection sequence (docs/shipbuilding §4.8): the units lifted into the
 * dock or onto the berth, in order, and the rule for marking one erected.
 *
 * A unit is an erection unit when its level says so. Which units it waits
 * for comes from the plan: the work-package dependencies of its packages
 * whose predecessor builds another erection unit (not one inside this unit —
 * its own blocks are assembled, not erected). A unit is erected only after
 * those are, and only if its crane can lift its gross weight.
 */
class ErectionService
{
    /**
     * The project's erection units, by berth and place in the sequence (units
     * not placed yet last), each with its plan and what it waits for.
     *
     * @return Collection<int, HullUnit>
     */
    public function sequence(Project $project): Collection
    {
        return HullUnit::with(['level:id,code,name', 'erectionFacility:id,code,name', 'erectionCrane:id,code,name,lift_capacity_t'])
            ->where('project_id', $project->id)
            ->whereHas('level', fn ($q) => $q->where('is_erection_unit', true))
            ->get()
            ->sortBy([
                fn ($a, $b) => strcmp((string) $a->erectionFacility?->code, (string) $b->erectionFacility?->code),
                fn ($a, $b) => ($a->erection_seq ?? PHP_INT_MAX) <=> ($b->erection_seq ?? PHP_INT_MAX),
                fn ($a, $b) => strnatcmp($a->code, $b->code),
            ])
            ->values();
    }

    /**
     * Planned erection window of a unit: from its erection work packages, or
     * null when it has none.
     *
     * @return array{start: ?CarbonInterface, end: ?CarbonInterface}
     */
    public function plannedWindow(HullUnit $unit): array
    {
        $orders = WorkPackage::with('workOrder:id,planned_start_at,planned_end_at')
            ->where('hull_unit_id', $unit->id)->where('stage', 'erection')->get()->pluck('workOrder')->filter();

        return ['start' => $orders->min('planned_start_at'), 'end' => $orders->max('planned_end_at')];
    }

    /**
     * The erection units this one has to wait for.
     *
     * @return Collection<int, HullUnit>
     */
    public function waitsFor(HullUnit $unit): Collection
    {
        $packages = WorkPackage::where('hull_unit_id', $unit->id)->pluck('id');
        if ($packages->isEmpty()) {
            return collect();
        }

        $unitIds = WorkPackage::query()
            ->whereIn('id', WpDependency::whereIn('successor_id', $packages)->select('predecessor_id'))
            ->whereNotNull('hull_unit_id')
            ->where('hull_unit_id', '!=', $unit->id)
            ->pluck('hull_unit_id')->unique();

        return HullUnit::with('level:id,is_erection_unit')
            ->whereIn('id', $unitIds)
            ->where('project_id', $unit->project_id)
            ->where('path', 'not like', $unit->path.'%') // not one of its own blocks
            ->get()
            ->filter(fn (HullUnit $u) => (bool) $u->level?->is_erection_unit)
            ->sortBy('code', SORT_NATURAL)
            ->values();
    }

    /**
     * What stops the unit from being marked erected now.
     *
     * @return list<string>
     */
    public function problems(HullUnit $unit): array
    {
        $problems = [];

        $waiting = $this->waitsFor($unit)->where('status', '!=', 'erected');
        if ($waiting->isNotEmpty()) {
            $problems[] = __(':unit waits for :units to be erected first.', [
                'unit' => $unit->code, 'units' => $waiting->pluck('code')->implode(', '),
            ]);
        }

        if ($crane = $this->craneProblem($unit, $unit->erection_crane_id)) {
            $problems[] = $crane;
        }

        return $problems;
    }

    /** Why the crane cannot lift the unit, or null. Gross weight counts; net when no gross is entered. */
    public function craneProblem(HullUnit $unit, ?int $craneId): ?string
    {
        $crane = $craneId ? \App\Shipbuilding\Models\Facility::find($craneId) : null;
        $weight = $unit->gross_weight_t ?? $unit->net_weight_t;
        if (! $crane || $crane->lift_capacity_t === null || $weight === null || (float) $weight <= (float) $crane->lift_capacity_t) {
            return null;
        }

        return __(':unit weighs :weight t; :crane lifts at most :limit t.', [
            'unit' => $unit->code, 'weight' => (float) $weight, 'crane' => $crane->code, 'limit' => (float) $crane->lift_capacity_t,
        ]);
    }

    public function erect(HullUnit $unit, ?CarbonInterface $at = null): HullUnit
    {
        if ($unit->status === 'erected') {
            throw ValidationException::withMessages(['status' => __(':unit is already erected.', ['unit' => $unit->code])]);
        }
        if (! $unit->level?->is_erection_unit) {
            throw ValidationException::withMessages(['status' => __(':unit is not an erection unit; it is erected with the unit it belongs to.', ['unit' => $unit->code])]);
        }
        if ($problems = $this->problems($unit)) {
            throw ValidationException::withMessages(['status' => $problems]);
        }

        $unit->forceFill(['status' => 'erected', 'erected_at' => $at ?? now()])->save();

        return $unit;
    }

    /** Swap the unit with its neighbour on the same berth (`-1` earlier, `1` later). */
    public function move(HullUnit $unit, int $direction): void
    {
        DB::transaction(function () use ($unit, $direction) {
            $project = Project::findOrFail($unit->project_id);
            $row = $this->sequence($project)->where('erection_facility_id', $unit->erection_facility_id)->values();

            // Number the berth's units 1..n in their current order first, so
            // units never placed get a place and a swap always has two ends.
            foreach ($row as $i => $u) {
                if ($u->erection_seq !== $i + 1) {
                    $u->forceFill(['erection_seq' => $i + 1])->save();
                }
            }

            $index = $row->search(fn (HullUnit $u) => $u->id === $unit->id);
            if ($index === false) {
                return;
            }
            $other = $row->get($index + ($direction < 0 ? -1 : 1));
            if (! $other) {
                return;
            }
            $mine = $row[$index]->erection_seq;
            $row[$index]->forceFill(['erection_seq' => $other->erection_seq])->save();
            $other->forceFill(['erection_seq' => $mine])->save();
        });
    }
}
