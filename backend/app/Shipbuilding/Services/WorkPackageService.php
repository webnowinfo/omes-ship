<?php

namespace App\Shipbuilding\Services;

use App\Models\WorkOrder;
use App\Services\WorkOrder\WorkOrderService;
use App\Shipbuilding\Models\Project;
use App\Shipbuilding\Models\WorkPackage;
use App\Shipbuilding\Models\WpDependency;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Work packages and the links between them.
 *
 * A package and its work order are always created, changed and deleted
 * together: the work order is what the shop floor executes (steps, operator
 * screens, labour booking), the package is what the project plans with.
 */
class WorkPackageService
{
    /** Fields that belong to the work order rather than the package. */
    private const ORDER_FIELDS = ['order_no', 'description', 'line_id', 'product_type_id', 'planned_start_at', 'planned_end_at'];

    public function __construct(private WorkOrderService $workOrders) {}

    /** @param  array<string, mixed>  $data  validated WorkPackageRequest input */
    public function create(Project $project, array $data): WorkPackage
    {
        return DB::transaction(function () use ($project, $data) {
            $workOrder = $this->workOrders->createWorkOrder([
                'order_no' => $data['order_no'],
                'description' => $data['description'] ?? null,
                'line_id' => $data['line_id'],
                'product_type_id' => $data['product_type_id'],
                'customer_id' => $project->customer_id,
                'planned_qty' => 1, // a package is one piece of work
                'planned_start_at' => Carbon::parse($data['planned_start_at'])->startOfDay(),
                'due_date' => Carbon::parse($data['planned_end_at'])->toDateString(),
            ]);
            // Dates are whole days: from the start of the first to the end of the last,
            // so a one-day package still ends after it starts (the work order insists).
            $workOrder->update(['planned_end_at' => Carbon::parse($data['planned_end_at'])->endOfDay()]);

            $package = WorkPackage::create([
                ...collect($data)->except(self::ORDER_FIELDS)->all(),
                'work_order_id' => $workOrder->id,
                'project_id' => $project->id,
            ]);
            app(QuantityFeedService::class)->refreshPackage($package);

            return $package;
        });
    }

    /** @param  array<string, mixed>  $data */
    public function update(WorkPackage $package, array $data): WorkPackage
    {
        return DB::transaction(function () use ($package, $data) {
            $order = $package->workOrder;
            $order->fill([
                'order_no' => $data['order_no'],
                'description' => $data['description'] ?? null,
                'planned_start_at' => Carbon::parse($data['planned_start_at'])->startOfDay(),
                'planned_end_at' => Carbon::parse($data['planned_end_at'])->endOfDay(),
                'due_date' => Carbon::parse($data['planned_end_at'])->toDateString(),
            ]);
            // Line and routing are fixed once work has started on the order.
            if (in_array($order->status, [WorkOrder::STATUS_PENDING, WorkOrder::STATUS_ACCEPTED], true)) {
                $order->line_id = $data['line_id'];
            }
            $order->save();

            $package->update(collect($data)->except(self::ORDER_FIELDS)->all());
            app(QuantityFeedService::class)->refreshPackage($package);

            return $package;
        });
    }

    /**
     * Soft-delete the package with its links and, while nothing has been done on
     * it yet, its work order. A package whose order has started is refused —
     * cancel the work order instead, so the booked work keeps its history.
     */
    public function delete(WorkPackage $package): void
    {
        $order = $package->workOrder;
        $untouched = $order === null
            || in_array($order->status, [WorkOrder::STATUS_PENDING, WorkOrder::STATUS_ACCEPTED, WorkOrder::STATUS_CANCELLED], true);

        if (! $untouched) {
            throw ValidationException::withMessages([
                'work_package' => __('Work has started on this package. Cancel its work order instead of deleting it.'),
            ]);
        }

        DB::transaction(function () use ($package, $order) {
            $package->delete();
            $order?->delete();
        });
    }

    /**
     * Link `$predecessor` → `$successor`. Both must belong to the same project,
     * the pair may exist only once, and the link may not close a loop.
     */
    public function link(WorkPackage $successor, WorkPackage $predecessor, string $type, float $lagDays): WpDependency
    {
        $fail = fn (string $message) => throw ValidationException::withMessages(['predecessor_id' => $message]);

        if ($predecessor->is($successor)) {
            $fail(__('A work package cannot depend on itself.'));
        }
        if ($predecessor->project_id !== $successor->project_id) {
            $fail(__('Both work packages must belong to the same project.'));
        }
        if (WpDependency::where('predecessor_id', $predecessor->id)->where('successor_id', $successor->id)->exists()) {
            $fail(__('This dependency already exists.'));
        }
        if ($this->reaches($successor->id, $predecessor->id)) {
            $fail(__('This dependency would create a loop: :name already depends on this package.', [
                'name' => $predecessor->workOrder?->order_no,
            ]));
        }

        return WpDependency::create([
            'predecessor_id' => $predecessor->id,
            'successor_id' => $successor->id,
            'type' => $type,
            'lag_days' => $lagDays,
        ]);
    }

    /** Whether `$to` can be reached from `$from` by following successor links. */
    private function reaches(int $from, int $to): bool
    {
        $seen = [];
        $queue = [$from];

        while ($queue) {
            $current = array_shift($queue);
            if ($current === $to) {
                return true;
            }
            if (isset($seen[$current])) {
                continue;
            }
            $seen[$current] = true;
            array_push($queue, ...WpDependency::where('predecessor_id', $current)->pluck('successor_id')->all());
        }

        return false;
    }
}
