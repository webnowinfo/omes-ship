<?php

namespace App\Shipbuilding\Services;

use App\Shipbuilding\Models\Trade;
use App\Shipbuilding\Models\WorkerProfile;
use App\Shipbuilding\Models\WorkPackageTradeHours;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Hours each trade is needed per week against the hours it has.
 *
 *   demand    a package's trade hours spread evenly over its planned days
 *   capacity  active workers whose shipyard trade it is × hours per worker
 *             per week (absences are not known to this copy of OpenMES, so
 *             capacity is the headcount at full time)
 */
class TradeLoadingService
{
    /**
     * @return array{weeks: list<string>, trades: list<array{id: int, name: string, workers: int, capacity: float, demand: list<float>}>}
     */
    public function weekly(CarbonInterface $from, int $weeks, float $hoursPerWorker, ?int $projectId = null): array
    {
        $from = CarbonImmutable::instance($from)->startOfWeek(CarbonInterface::MONDAY);
        $to = $from->addWeeks($weeks);
        $weekKeys = array_map(fn ($i) => $from->addWeeks($i)->toDateString(), range(0, $weeks - 1));

        $rows = WorkPackageTradeHours::query()
            ->with('workPackage.workOrder:id,planned_start_at,planned_end_at')
            ->whereHas('workPackage', fn ($q) => $q->when($projectId, fn ($q) => $q->where('project_id', $projectId)))
            ->get();

        $demand = [];
        foreach ($rows as $row) {
            $order = $row->workPackage?->workOrder;
            if (! $order?->planned_start_at || ! $order?->planned_end_at) {
                continue;
            }
            $start = CarbonImmutable::parse($order->planned_start_at)->startOfDay();
            $end = CarbonImmutable::parse($order->planned_end_at)->startOfDay();
            $days = max(1, (int) $start->diffInDays($end) + 1);
            $perDay = (float) $row->budget_hours / $days;

            for ($day = max($start, $from); $day <= $end && $day < $to; $day = $day->addDay()) {
                $index = intdiv((int) $from->diffInDays($day), 7);
                $demand[$row->trade_id][$index] = ($demand[$row->trade_id][$index] ?? 0) + $perDay;
            }
        }

        $workers = WorkerProfile::whereNotNull('trade_id')
            ->whereHas('worker', fn ($q) => $q->where('is_active', true))
            ->selectRaw('trade_id, count(*) as headcount')
            ->groupBy('trade_id')
            ->pluck('headcount', 'trade_id');

        $tradeIds = collect(array_keys($demand))->merge($workers->keys())->unique();

        return [
            'weeks' => $weekKeys,
            'trades' => Trade::whereIn('id', $tradeIds)->orderBy('name')->get()->map(fn (Trade $t) => [
                'id' => $t->id,
                'name' => $t->name,
                'workers' => (int) ($workers[$t->id] ?? 0),
                'capacity' => round((int) ($workers[$t->id] ?? 0) * $hoursPerWorker, 1),
                'demand' => array_map(fn ($i) => round($demand[$t->id][$i] ?? 0, 1), range(0, $weeks - 1)),
            ])->values()->all(),
        ];
    }
}
