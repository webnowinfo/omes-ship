<?php

namespace App\Shipbuilding\Services;

use App\Models\User;
use App\Shipbuilding\Models\PipeSpool;
use App\Shipbuilding\Models\WeldJoint;
use App\Shipbuilding\Models\Zone;
use Illuminate\Validation\ValidationException;

/**
 * A pipe spool's way from the isometric to the tested system (docs/shipbuilding
 * §6.1): one status at a time, each with its condition.
 *
 *   ndt_accepted     every weld joint of the spool accepted — and at least one
 *   pressure_tested  a test pressure on the spool
 *   installed        only from delivered, in its planned zone (or below it)
 *
 * A weld joint that leaves "accepted" (a rejected examination, a new joint)
 * sends a spool that is NDT accepted but not yet installed back to welded.
 */
class SpoolService
{
    public function next(PipeSpool $spool): ?string
    {
        $i = array_search($spool->status, PipeSpool::STATUSES, true);

        return $i === false ? null : (PipeSpool::STATUSES[$i + 1] ?? null);
    }

    /** Why the spool can't move on to `$to`; null when it can. */
    public function problem(PipeSpool $spool, string $to): ?string
    {
        return match ($to) {
            'ndt_accepted' => $this->ndtProblem($spool),
            'pressure_tested' => $spool->test_pressure_bar === null
                ? __('Spool :spool has no test pressure — enter it before recording the pressure test.', ['spool' => $spool->spool_no])
                : null,
            default => null,
        };
    }

    public function ndtProblem(PipeSpool $spool): ?string
    {
        $joints = $spool->joints()->get(['id', 'joint_no', 'status']);
        if ($joints->isEmpty()) {
            return __('Spool :spool has no weld joints — record its welds on the weld map, linked to the spool.', ['spool' => $spool->spool_no]);
        }
        $open = $joints->where('status', '!=', 'accepted');

        return $open->isEmpty() ? null : __('Spool :spool still has :n weld joint(s) not accepted: :joints.', [
            'spool' => $spool->spool_no, 'n' => $open->count(), 'joints' => $open->pluck('joint_no')->sort(SORT_NATURAL)->take(5)->implode(', '),
        ]);
    }

    /** One status forward; "installed" goes through the zone check with the spool's planned zone. */
    public function advance(PipeSpool $spool, User $by): PipeSpool
    {
        $to = $this->next($spool) ?? throw ValidationException::withMessages(['status' => __('Spool :spool is already system tested.', ['spool' => $spool->spool_no])]);
        if ($to === 'installed') {
            $zone = $spool->zone ?? throw ValidationException::withMessages(['status' => __('Spool :spool has no planned zone — install it at the spool station by scanning the zone.', ['spool' => $spool->spool_no])]);

            return $this->install($spool, $zone, $by);
        }
        if ($problem = $this->problem($spool, $to)) {
            throw ValidationException::withMessages(['status' => $problem]);
        }
        $spool->status = $to;
        if ($to === 'pressure_tested') {
            $spool->pressure_tested_at = now();
        }
        $spool->save();

        return $spool;
    }

    /** Why the spool can't be installed in the scanned zone; null when it can. */
    public function installProblem(PipeSpool $spool, Zone $zone): ?string
    {
        if ($zone->project_id !== $spool->project_id) {
            return __('Zone :zone belongs to another project.', ['zone' => $zone->code]);
        }
        if ($spool->status !== 'delivered') {
            return $spool->atLeast('installed')
                ? __('Spool :spool is already installed.', ['spool' => $spool->spool_no])
                : __('Spool :spool is not delivered yet — only delivered spools are installed.', ['spool' => $spool->spool_no]);
        }
        if ($spool->zone_id && ! in_array($zone->id, $spool->zone?->subtreeIds() ?? [$spool->zone_id], true)) {
            return __('Wrong zone: spool :spool is planned for :planned, not :zone.', ['spool' => $spool->spool_no, 'planned' => $spool->zone?->code, 'zone' => $zone->code]);
        }

        return null;
    }

    public function install(PipeSpool $spool, Zone $zone, User $by): PipeSpool
    {
        if ($problem = $this->installProblem($spool, $zone)) {
            throw ValidationException::withMessages(['zone' => $problem]);
        }
        $spool->forceFill([
            'status' => 'installed', 'zone_id' => $zone->id, 'location' => null,
            'installed_at' => now(), 'installed_by_id' => $by->id,
        ])->save();

        return $spool;
    }

    /** A joint that is no longer accepted takes its spool back to welded (until the spool is installed). */
    public function jointChanged(WeldJoint $joint): void
    {
        if (! $joint->spool_id || $joint->status === 'accepted') {
            return;
        }
        $spool = PipeSpool::find($joint->spool_id);
        if ($spool && $spool->atLeast('ndt_accepted') && ! $spool->atLeast('installed')) {
            $spool->forceFill(['status' => 'welded', 'pressure_tested_at' => null])->save();
        }
    }
}
