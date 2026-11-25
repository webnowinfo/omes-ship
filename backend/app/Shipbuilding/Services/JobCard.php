<?php

namespace App\Shipbuilding\Services;

use App\Shipbuilding\Http\Controllers\WorkPackageController;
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
            ])),
        ];
    }

    private static function hours(float $hours): string
    {
        return rtrim(rtrim(number_format($hours, 1, '.', ''), '0'), '.');
    }
}
