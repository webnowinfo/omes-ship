<?php

namespace Database\Factories\Shipbuilding\Models;

use App\Models\Worker;
use App\Shipbuilding\Models\Trade;
use App\Shipbuilding\Models\WorkerProfile;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<WorkerProfile> */
class WorkerProfileFactory extends Factory
{
    protected $model = WorkerProfile::class;

    public function definition(): array
    {
        return [
            'worker_id' => Worker::factory(),
            'trade_id' => Trade::factory(),
            'contractor_company_id' => null,
            'badge_no' => null,
        ];
    }
}
