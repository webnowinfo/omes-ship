<?php

namespace Database\Factories\Shipbuilding\Models;

use App\Shipbuilding\Models\Milestone;
use App\Shipbuilding\Models\Project;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Milestone> */
class MilestoneFactory extends Factory
{
    protected $model = Milestone::class;

    public function definition(): array
    {
        return [
            'project_id' => Project::factory(),
            'type' => 'custom',
            'name' => fake()->words(2, true),
            'planned_date' => '2026-09-01',
            'sort_order' => 10,
        ];
    }
}
