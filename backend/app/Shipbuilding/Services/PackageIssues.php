<?php

namespace App\Shipbuilding\Services;

use App\Models\Issue;
use App\Models\IssueType;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\IssueService;
use App\Shipbuilding\Models\HullUnit;
use App\Shipbuilding\Models\IssueLink;
use App\Shipbuilding\Models\WorkPackage;

/**
 * Raising a blocking issue on "the unit's open work package" — shared by the
 * drawing change impact (DRAWING_REV), weld and NDT rejections (WELD_DEFECT),
 * dimensional deviations (DIM_DEVIATION) and hold points (HOLD_POINT).
 *
 * The open package of a unit is its earliest-planned package whose work
 * order is not finished, cancelled or rejected — the unit's own, else the
 * nearest unit above it that has one. An issue type a plant does not have
 * yet is created, blocking, on first use.
 */
class PackageIssues
{
    public const TYPES = [
        'DRAWING_REV' => ['Drawing Revision Conflict', 'HIGH'],
        'WELD_DEFECT' => ['Weld Defect (NDT Indication)', 'HIGH'],
        'DIM_DEVIATION' => ['Dimensional Deviation', 'HIGH'],
        'HOLD_POINT' => ['Inspection Hold Point', 'HIGH'],
    ];

    public function __construct(private IssueService $issues) {}

    /** The open package of a unit, optionally only of one stage. */
    public function openPackage(HullUnit $unit, ?string $stage = null): ?WorkPackage
    {
        $ids = array_reverse(array_map('intval', array_filter(explode('/', trim($unit->path, '/')))));
        foreach ($ids as $id) {
            $package = WorkPackage::query()
                ->join('work_orders', 'work_orders.id', '=', 'sb_work_packages.work_order_id')
                ->where('sb_work_packages.hull_unit_id', $id)
                ->when($stage, fn ($q) => $q->where('sb_work_packages.stage', $stage))
                ->whereNotIn('work_orders.status', [WorkOrder::STATUS_DONE, WorkOrder::STATUS_CANCELLED, WorkOrder::STATUS_REJECTED])
                ->orderBy('work_orders.planned_start_at')
                ->select('sb_work_packages.*')
                ->first();
            if ($package) {
                return $package;
            }
        }

        return null;
    }

    /**
     * Raise a blocking issue of `$type` on the package's work order, linked
     * (`$link`: hull_unit_id, weld_joint_id, system_id) to what it concerns.
     */
    public function raise(string $type, WorkPackage $package, string $title, string $description, ?User $by, array $link = []): Issue
    {
        [$name, $severity] = self::TYPES[$type] ?? [$type, 'HIGH'];
        $issueType = IssueType::firstOrCreate(['code' => $type], ['name' => $name, 'severity' => $severity, 'is_blocking' => true, 'is_active' => true]);

        $issue = $this->issues->createIssue([
            'work_order_id' => $package->work_order_id,
            'issue_type_id' => $issueType->id,
            'title' => $title,
            'description' => $description,
            'reported_by_id' => $by?->id,
        ]);
        IssueLink::create([
            'issue_id' => $issue->id, 'project_id' => $package->project_id,
            'hull_unit_id' => $link['hull_unit_id'] ?? $package->hull_unit_id,
            'weld_joint_id' => $link['weld_joint_id'] ?? null,
            'system_id' => $link['system_id'] ?? null,
        ]);

        return $issue;
    }
}
