<?php

namespace Database\Factories\Shipbuilding\Models;

use App\Shipbuilding\Models\Project;
use App\Shipbuilding\Models\PunchItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<PunchItem> */
class PunchItemFactory extends Factory
{
    protected $model = PunchItem::class;

    public function definition(): array
    {
        return [
            'project_id' => Project::factory(), 'punch_no' => fake()->unique()->bothify('PL-9###'), 'category' => 'B',
            'description' => 'Missing pipe clamp', 'raised_by_party' => 'yard_qc', 'status' => 'open',
        ];
    }
}
