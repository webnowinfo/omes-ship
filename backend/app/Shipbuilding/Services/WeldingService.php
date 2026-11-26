<?php

namespace App\Shipbuilding\Services;

use App\Models\User;
use App\Shipbuilding\Models\WelderContinuity;
use App\Shipbuilding\Models\WelderScope;
use App\Shipbuilding\Models\WorkerQualification;
use App\Shipbuilding\Models\Wps;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Welding procedures and welder qualification (docs/shipbuilding §5.2).
 *
 * A WPS revision is approved only with a PQR or a class approval behind it,
 * and approving it withdraws the code's earlier approved revision.
 *
 * A welder may weld while their welding qualification is in date (expiring
 * still counts), its scan is on file when the type requires one, its scope
 * is recorded, and continuity was confirmed within the last six months
 * (ISO 9606-1 §9.2). Continuity is "due" in the last 30 days before that.
 *
 * `scopeProblems()` compares one scope (a welder's or a WPS's) with a weld:
 * Phase 3b uses it for every weld record; here it decides which welders a
 * WPS can be given to. Matching is strict — same process, joint type and
 * material group — because the wider ISO 9606-1 ranges (a BW test covering
 * fillets, group 1.2 covering 1.1) depend on details only the certificate
 * holds; record the scope the certificate states.
 */
class WeldingService
{
    public const CONTINUITY_MONTHS = 6;

    public const CONTINUITY_DUE_DAYS = 30;

    public function approve(Wps $wps, User $by): void
    {
        if ($wps->status !== 'draft') {
            throw ValidationException::withMessages(['status' => __('Only a draft revision can be approved.')]);
        }
        if (! $wps->pqr_id && blank($wps->class_approval)) {
            throw ValidationException::withMessages(['status' => __(':wps needs a PQR or a class approval before it is approved.', ['wps' => $wps->label()])]);
        }

        DB::transaction(function () use ($wps, $by) {
            Wps::where('code', $wps->code)->where('status', 'approved')->where('id', '!=', $wps->id)
                ->get()->each(fn (Wps $old) => $old->forceFill(['status' => 'withdrawn'])->save());
            $wps->forceFill(['status' => 'approved', 'approved_at' => now(), 'approved_by_id' => $by->id])->save();
        });
    }

    public function withdraw(Wps $wps): void
    {
        if ($wps->status !== 'approved') {
            throw ValidationException::withMessages(['status' => __('Only an approved revision can be withdrawn.')]);
        }
        $wps->forceFill(['status' => 'withdrawn'])->save();
    }

    /** A new draft revision, copied from this one. */
    public function newRevision(Wps $wps, string $revision): Wps
    {
        if (Wps::where('code', $wps->code)->where('revision', $revision)->exists()) {
            throw ValidationException::withMessages(['revision' => __(':code already has revision :rev.', ['code' => $wps->code, 'rev' => $revision])]);
        }

        $copy = $wps->replicate(['status', 'approved_at', 'approved_by_id', 'deleted_at', 'deleted_by_id']);
        $copy->revision = $revision;
        $copy->status = 'draft';
        $copy->save();

        return $copy;
    }

    /** When continuity next has to be confirmed, or null when it never was. */
    public function continuityDueOn(WelderScope $scope): ?CarbonInterface
    {
        return $scope->last_continuity_at?->copy()->addMonthsNoOverflow(self::CONTINUITY_MONTHS);
    }

    /** `none` | `overdue` | `due` | `ok` */
    public function continuityStatus(WelderScope $scope, ?CarbonInterface $today = null): string
    {
        $today = ($today ?? today())->copy()->startOfDay();
        $due = $this->continuityDueOn($scope);

        return match (true) {
            $due === null => 'none',
            $due->lt($today) => 'overdue',
            $due->lte($today->copy()->addDays(self::CONTINUITY_DUE_DAYS)) => 'due',
            default => 'ok',
        };
    }

    /**
     * Why the welder may not weld under this qualification today; empty when
     * they may.
     *
     * @return list<string>
     */
    public function welderProblems(WorkerQualification $qualification, ?CarbonInterface $today = null): array
    {
        $problems = [];
        $status = $qualification->status($today);
        $code = $qualification->certificate_no ?? $qualification->type?->name;

        if ($status === WorkerQualification::STATUS_EXPIRED) {
            $problems[] = __(':cert expired on :date.', ['cert' => $code, 'date' => $qualification->expires_at?->toDateString()]);
        } elseif ($status === WorkerQualification::STATUS_MISSING_DOCUMENT) {
            $problems[] = __('The certificate scan of :cert is not on file.', ['cert' => $code]);
        }

        $scope = $qualification->welderScope;
        if (! $scope) {
            $problems[] = __('The scope of :cert is not recorded.', ['cert' => $code]);
        } else {
            $continuity = $this->continuityStatus($scope, $today);
            if ($continuity === 'none') {
                $problems[] = __('Continuity of :cert has never been confirmed.', ['cert' => $code]);
            } elseif ($continuity === 'overdue') {
                $problems[] = __('Continuity of :cert lapsed on :date.', ['cert' => $code, 'date' => $this->continuityDueOn($scope)->toDateString()]);
            }
        }

        return $problems;
    }

    /**
     * Where a scope (welder or WPS) does not cover a weld. Null arguments are
     * not checked.
     *
     * @param  array{process: ?string, joint_type: ?string, material_group: ?string, thickness_min_mm: mixed, thickness_max_mm: mixed, positions: ?array}  $scope
     * @return list<string>
     */
    public function scopeProblems(array $scope, ?string $process, ?string $jointType, ?string $group, ?float $thickness, ?string $position): array
    {
        $problems = [];
        if ($process !== null && $scope['process'] !== $process) {
            $problems[] = __('process :have, not :need', ['have' => $scope['process'], 'need' => $process]);
        }
        if ($jointType !== null && $scope['joint_type'] !== $jointType) {
            $problems[] = __('joint type :have, not :need', ['have' => $scope['joint_type'], 'need' => $jointType]);
        }
        if ($group !== null && $scope['material_group'] !== $group) {
            $problems[] = __('material group :have, not :need', ['have' => $scope['material_group'], 'need' => $group]);
        }
        if ($thickness !== null && ($thickness < (float) $scope['thickness_min_mm'] || $thickness > (float) $scope['thickness_max_mm'])) {
            $problems[] = __('thickness :min–:max mm, not :need mm', ['min' => (float) $scope['thickness_min_mm'], 'max' => (float) $scope['thickness_max_mm'], 'need' => $thickness]);
        }
        if ($position !== null && ! in_array($position, $scope['positions'] ?? [], true)) {
            $problems[] = __('positions :have, not :need', ['have' => implode(', ', $scope['positions'] ?? []), 'need' => $position]);
        }

        return $problems;
    }

    /**
     * Where a welder's scope falls short of a WPS: the process, joint type and
     * material group must match, and the thickness range and positions must
     * overlap (each weld is then checked exactly in Phase 3b).
     *
     * @return list<string>
     */
    public function scopeVsWps(WelderScope $scope, Wps $wps): array
    {
        $problems = $this->scopeProblems($scope->only(['process', 'joint_type', 'material_group', 'thickness_min_mm', 'thickness_max_mm', 'positions']), $wps->process, $wps->joint_type, $wps->material_group, null, null);

        if ((float) $scope->thickness_max_mm < (float) $wps->thickness_min_mm || (float) $scope->thickness_min_mm > (float) $wps->thickness_max_mm) {
            $problems[] = __('thickness :min–:max mm, outside the WPS range', ['min' => (float) $scope->thickness_min_mm, 'max' => (float) $scope->thickness_max_mm]);
        }
        if (array_intersect($scope->positions ?? [], $wps->positions ?? []) === []) {
            $problems[] = __('no position of the WPS');
        }

        return $problems;
    }

    public function confirmContinuity(WelderScope $scope, User $by, CarbonInterface $on, ?string $note = null): void
    {
        $qualification = $scope->qualification;
        if ($qualification?->status($on) === WorkerQualification::STATUS_EXPIRED) {
            throw ValidationException::withMessages(['confirmed_on' => __('An expired qualification cannot be confirmed. Record the renewed certificate first.')]);
        }
        if ($scope->last_continuity_at && $on->lt($scope->last_continuity_at)) {
            throw ValidationException::withMessages(['confirmed_on' => __('Continuity was already confirmed on :date.', ['date' => $scope->last_continuity_at->toDateString()])]);
        }

        DB::transaction(function () use ($scope, $by, $on, $note) {
            WelderContinuity::create(['welder_scope_id' => $scope->id, 'confirmed_on' => $on->toDateString(), 'confirmed_by_id' => $by->id, 'note' => $note]);
            $scope->forceFill(['last_continuity_at' => $on->toDateString(), 'continuity_confirmed_by_id' => $by->id])->save();
        });
    }
}
