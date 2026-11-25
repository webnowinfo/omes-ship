<?php

namespace Database\Factories\Shipbuilding\Models;

use App\Models\WorkOrder;
use App\Shipbuilding\Models\Project;
use App\Shipbuilding\Models\WorkPackage;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<WorkPackage> */
class WorkPackageFactory extends Factory
{
    protected $model = WorkPackage::class;

    public function definition(): array
    {
        return [
            'work_order_id' => WorkOrder::factory(),
            'project_id' => Project::factory(),
            'stage' => 'block_assembly',
            'discipline' => 'hull',
            'budget_hours' => 400,
            'progress_method' => 'manual',
            'progress_pct' => 0,
        ];
    }

    /** A package whose work order is planned over the given whole days. */
    public function planned(string $start, string $end): static
    {
        return $this->state(fn () => ['work_order_id' => WorkOrder::factory()->create([
            'planned_start_at' => $start.' 00:00:00',
            'planned_end_at' => $end.' 23:59:59',
        ])->id]);
    }
}
