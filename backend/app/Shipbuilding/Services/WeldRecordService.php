<?php

namespace App\Shipbuilding\Services;

use App\Models\MaterialLot;
use App\Models\User;
use App\Models\Worker;
use App\Shipbuilding\Models\QualificationType;
use App\Shipbuilding\Models\WeldJoint;
use App\Shipbuilding\Models\WeldRecord;
use App\Shipbuilding\Models\WorkerQualification;
use App\Shipbuilding\Models\Wps;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Weld records and the qualification check behind each (docs/shipbuilding §5.2).
 *
 * A weld is refused, with the reason, when:
 *  - the joint is not fitted (or already inspected — reject it to repair it);
 *  - the WPS is not approved, is not the joint's WPS, or does not cover the
 *    joint's type, material group, thickness or position;
 *  - none of the welder's welding qualifications is valid today (in date,
 *    scan on file, continuity confirmed) and covers the WPS process and the
 *    joint;
 *  - the consumable lot is not released, has expired, or is not the WPS
 *    consumable (and a lot is required when the WPS names its stock item);
 *  - the measured preheat is below the WPS minimum.
 *
 * Visual examination after welding: accepted → `vt_accepted` when NDT is
 * still due, else `accepted`; rejected → `repair`, a repair count, and a
 * blocking WELD_DEFECT issue on the unit's open work package.
 */
class WeldRecordService
{
    public function __construct(private WeldingService $welding, private PackageIssues $issues) {}

    /**
     * Problems per form field (`joint`, `worker_id`, `wps_id`, `consumable_lot`, `preheat_measured_c`),
     * and the qualification the weld would be made under.
     *
     * @return array{problems: array<string, list<string>>, qualification: ?WorkerQualification}
     */
    public function check(WeldJoint $joint, Worker $worker, ?Wps $wps, ?MaterialLot $lot, ?int $preheat = null, ?CarbonInterface $at = null): array
    {
        $problems = [];
        $add = function (string $field, string $message) use (&$problems) {
            $problems[$field][] = $message;
        };
        $joint->loadMissing('partA', 'partB', 'wps');
        $group = $joint->effectiveMaterialGroup();
        $thickness = $joint->effectiveThickness();

        match ($joint->status) {
            'planned' => $add('joint', __('Joint :joint is not fitted yet.', ['joint' => $joint->joint_no])),
            'vt_accepted', 'ndt_pending', 'accepted' => $add('joint', __('Joint :joint is already examined. Reject it to weld a repair.', ['joint' => $joint->joint_no])),
            default => null,
        };

        if (! $wps) {
            $add('wps_id', __('Choose a WPS.'));
        } else {
            if ($wps->status !== 'approved') {
                $add('wps_id', __(':wps is not approved.', ['wps' => $wps->label()]));
            }
            if ($joint->wps && $joint->wps->code !== $wps->code) {
                $add('wps_id', __('Joint :joint is to be welded to :assigned, not :wps.', ['joint' => $joint->joint_no, 'assigned' => $joint->wps->code, 'wps' => $wps->label()]));
            }
            $gaps = $this->welding->scopeProblems($wps->only(['process', 'joint_type', 'material_group', 'thickness_min_mm', 'thickness_max_mm', 'positions']), null, $joint->joint_type, $group, $thickness, $joint->position);
            if ($gaps) {
                $add('wps_id', __(':wps does not cover the joint: :gaps.', ['wps' => $wps->label(), 'gaps' => implode('; ', $gaps)]));
            }
        }

        $qualification = null;
        if ($wps) {
            [$qualification, $reasons] = $this->qualificationFor($worker, $wps, $joint, $group, $thickness, $at);
            if (! $qualification) {
                $add('worker_id', $reasons === []
                    ? __(':worker holds no welding qualification.', ['worker' => $worker->name])
                    : __(':worker is not qualified for this weld: :reasons.', ['worker' => $worker->name, 'reasons' => implode(' | ', $reasons)]));
            }
        }

        if ($lot) {
            if ($lot->status !== MaterialLot::STATUS_RELEASED || $lot->isExpired()) {
                $add('consumable_lot', __('Consumable lot :lot is :status and cannot be used.', ['lot' => $lot->lot_number, 'status' => mb_strtolower(__($lot->isExpired() ? 'Expired' : ucfirst($lot->status)))]));
            }
            if ($wps?->consumable_material_id && $lot->material_id !== $wps->consumable_material_id) {
                $add('consumable_lot', __('Lot :lot is not the consumable of :wps (:material).', ['lot' => $lot->lot_number, 'wps' => $wps->label(), 'material' => $wps->consumable?->code]));
            }
        } elseif ($wps?->consumable_material_id) {
            $add('consumable_lot', __('Scan the consumable lot (:material).', ['material' => $wps->consumable?->code]));
        }

        if ($preheat !== null && $wps?->preheat_min_c !== null && $preheat < $wps->preheat_min_c) {
            $add('preheat_measured_c', __('Preheat :measured °C is below the WPS minimum of :min °C.', ['measured' => $preheat, 'min' => $wps->preheat_min_c]));
        }

        return ['problems' => $problems, 'qualification' => $qualification];
    }

    /** The approved WPS that cover the joint and that this welder may weld to. @return Collection<int, Wps> */
    public function wpsOptions(WeldJoint $joint, Worker $worker): Collection
    {
        $joint->loadMissing('partA', 'partB', 'wps');
        $group = $joint->effectiveMaterialGroup();
        $thickness = $joint->effectiveThickness();

        return Wps::where('status', 'approved')->orderBy('code')->get()
            ->filter(fn (Wps $w) => (! $joint->wps || $joint->wps->code === $w->code)
                && $this->welding->scopeProblems($w->only(['process', 'joint_type', 'material_group', 'thickness_min_mm', 'thickness_max_mm', 'positions']), null, $joint->joint_type, $group, $thickness, $joint->position) === []
                && $this->qualificationFor($worker, $w, $joint, $group, $thickness)[0] !== null)
            ->values();
    }

    public function record(WeldJoint $joint, array $data, User $by): WeldRecord
    {
        $worker = Worker::findOrFail($data['worker_id']);
        $wps = Wps::find($data['wps_id'] ?? null);
        $lot = filled($data['consumable_lot'] ?? null) ? MaterialLot::where('lot_number', trim($data['consumable_lot']))->first() : null;
        $check = $this->check($joint, $worker, $wps, $lot, isset($data['preheat_measured_c']) ? (int) $data['preheat_measured_c'] : null);
        if ($check['problems'] !== []) {
            throw ValidationException::withMessages($check['problems']);
        }

        return DB::transaction(function () use ($joint, $data, $by, $worker, $wps, $lot, $check) {
            $record = WeldRecord::create([
                'weld_joint_id' => $joint->id, 'worker_id' => $worker->id, 'worker_qualification_id' => $check['qualification']?->id,
                'wps_id' => $wps->id, 'consumable_lot_id' => $lot?->id, 'work_order_id' => $data['work_order_id'] ?? null,
                'welded_at' => $data['welded_at'] ?? now(), 'length_mm' => $data['length_mm'] ?? null,
                'preheat_measured_c' => $data['preheat_measured_c'] ?? null, 'is_repair' => $joint->status === 'repair', 'recorded_by_id' => $by->id,
            ]);
            $joint->forceFill(['status' => 'welded', 'wps_id' => $joint->wps_id ?? $wps->id])->save();

            return $record;
        });
    }

    public function markFitted(WeldJoint $joint): void
    {
        if ($joint->status !== 'planned') {
            throw ValidationException::withMessages(['status' => __('Joint :joint is already fitted.', ['joint' => $joint->joint_no])]);
        }
        $joint->forceFill(['status' => 'fitted', 'fitted_at' => now()])->save();
    }

    public function acceptVisual(WeldJoint $joint): void
    {
        if ($joint->status !== 'welded') {
            throw ValidationException::withMessages(['status' => __('Only a welded joint is examined visually.')]);
        }
        $joint->forceFill($joint->needsNdt() ? ['status' => 'vt_accepted'] : ['status' => 'accepted', 'accepted_at' => now()])->save();
    }

    /** A rejection (visual here, NDT in Phase 3c): the joint goes to repair and its package is blocked. */
    public function reject(WeldJoint $joint, string $method, string $reason, ?User $by): void
    {
        DB::transaction(function () use ($joint, $method, $reason, $by) {
            $joint->forceFill(['status' => 'repair', 'repair_count' => $joint->repair_count + 1, 'accepted_at' => null])->save();
            $unit = $joint->hullUnit;
            $package = $unit ? $this->issues->openPackage($unit) : null;
            if ($package) {
                $this->issues->raise('WELD_DEFECT', $package,
                    __(':method reject on joint :joint (R:n)', ['method' => $method, 'joint' => $joint->joint_no, 'n' => $joint->repair_count]),
                    __('Joint :joint of :unit was rejected: :reason. Repair it to the WPS and examine it again.', ['joint' => $joint->joint_no, 'unit' => $unit->code, 'reason' => $reason]),
                    $by,
                    ['hull_unit_id' => $unit->id, 'weld_joint_id' => $joint->id],
                );
            }
        });
    }

    public function rejectVisual(WeldJoint $joint, string $reason, ?User $by): void
    {
        if (! in_array($joint->status, ['welded', 'vt_accepted'], true)) {
            throw ValidationException::withMessages(['status' => __('Only a welded joint is examined visually.')]);
        }
        $this->reject($joint, 'VT', $reason, $by);
    }

    /** Remove a record entered by mistake, before the joint is examined. */
    public function deleteRecord(WeldRecord $record): void
    {
        $joint = $record->joint;
        if ($joint && ! in_array($joint->status, ['welded', 'repair'], true)) {
            throw ValidationException::withMessages(['record' => __('The joint is already examined; its weld records are kept.')]);
        }
        DB::transaction(function () use ($record, $joint) {
            $record->delete();
            if (! $joint || $joint->status !== 'welded') {
                return;
            }
            // Each rejection needs a repair weld after it: with fewer repair records than
            // rejections the joint is back in repair; with no records at all, back to fitted.
            $repairs = $joint->records()->where('is_repair', true)->count();
            $status = match (true) {
                $joint->repair_count > $repairs => 'repair',
                ! $joint->records()->exists() => 'fitted',
                default => 'welded',
            };
            $joint->forceFill(['status' => $status])->save();
        });
    }

    /**
     * The welder's first welding qualification valid today that covers the
     * WPS process and the joint, or null with the reason per qualification.
     *
     * @return array{0: ?WorkerQualification, 1: list<string>}
     */
    private function qualificationFor(Worker $worker, Wps $wps, WeldJoint $joint, ?string $group, ?float $thickness, ?CarbonInterface $at = null): array
    {
        $reasons = [];
        $qualifications = WorkerQualification::with(['type', 'welderScope'])->where('worker_id', $worker->id)
            ->whereHas('type', fn ($q) => $q->where('category', QualificationType::CATEGORY_WELDING))->get();

        foreach ($qualifications as $q) {
            $problems = $this->welding->welderProblems($q, $at);
            if ($q->welderScope) {
                $problems = [...$problems, ...$this->welding->scopeProblems(
                    $q->welderScope->only(['process', 'joint_type', 'material_group', 'thickness_min_mm', 'thickness_max_mm', 'positions']),
                    $wps->process, $joint->joint_type, $group, $thickness, $joint->position,
                )];
            }
            if ($problems === []) {
                return [$q, []];
            }
            $reasons[] = ($q->certificate_no ?? $q->type?->name).': '.implode('; ', $problems);
        }

        return [null, $reasons];
    }
}
