<?php

namespace App\Shipbuilding\Services;

use App\Shipbuilding\Http\Controllers\WorkPackageController;
use App\Shipbuilding\Models\HullUnit;
use App\Shipbuilding\Models\WeldJoint;
use App\Shipbuilding\Models\WorkPackage;

/**
 * The work-package section on the operator's work order screen: project,
 * vessel, stage and discipline, and booked against budgeted hours.
 * Null — nothing rendered — for an order that is not a work package.
 */
class JobCard
{
    /** @return array{title: string, metric: string, body: string}|null */
    public static function forWorkOrder(int $workOrderId): ?array
    {
        $package = WorkPackage::with('project.vessel')->where('work_order_id', $workOrderId)->first();
        if (! $package) {
            return null;
        }

        $budget = (float) $package->budget_hours;
        $booked = round(WorkPackageController::bookedHours([$workOrderId])[$workOrderId] ?? 0, 1);

        return [
            'title' => __('Work package · :project', ['project' => $package->project->code]),
            'metric' => match (true) {
                $budget <= 0 => __(':booked h booked', ['booked' => $booked]),
                $booked > $budget => __(':booked of :budget h booked — over budget', ['booked' => $booked, 'budget' => self::hours($budget)]),
                default => __(':booked of :budget h booked', ['booked' => $booked, 'budget' => self::hours($budget)]),
            },
            'body' => implode(' · ', array_filter([
                $package->project->vessel?->displayName(),
                __(WorkPackage::STAGE_LABELS[$package->stage] ?? $package->stage),
                __(WorkPackage::DISCIPLINE_LABELS[$package->discipline] ?? $package->discipline),
                $package->project->name,
                self::welds($package),
            ])),
        ];
    }

    /** The weld state of the package's unit (and everything under it), when it has joints. */
    private static function welds(WorkPackage $package): ?string
    {
        $unit = $package->hull_unit_id ? HullUnit::find($package->hull_unit_id) : null;
        if (! $unit) {
            return null;
        }
        $counts = WeldJoint::whereIn('hull_unit_id', HullUnit::inSubtreeOf($unit)->select('id'))->selectRaw('status, COUNT(*) AS n')->groupBy('status')->pluck('n', 'status');
        $total = (int) $counts->sum();
        if ($total === 0) {
            return null;
        }
        $done = (int) $counts->only(['welded', 'vt_accepted', 'ndt_pending', 'accepted'])->sum();

        return trim(__('Welds of :unit: :done of :total welded', ['unit' => $unit->code, 'done' => $done, 'total' => $total])
            .(($counts['repair'] ?? 0) > 0 ? ', '.__(':n in repair', ['n' => $counts['repair']]) : ''));
    }

    private static function hours(float $hours): string
    {
        return rtrim(rtrim(number_format($hours, 1, '.', ''), '0'), '.');
    }
}
