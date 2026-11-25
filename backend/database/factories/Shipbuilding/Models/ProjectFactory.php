<?php

namespace Database\Factories\Shipbuilding\Models;

use App\Shipbuilding\Models\Project;
use App\Shipbuilding\Models\Vessel;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Project> */
class ProjectFactory extends Factory
{
    protected $model = Project::class;

    public function definition(): array
    {
        return [
            'code' => fake()->unique()->bothify('PRJ-###'),
            'name' => fake()->sentence(3),
            'type' => 'newbuild',
            'vessel_id' => Vessel::factory(),
            'status' => 'active',
            'planned_start_date' => '2026-01-05',
            'planned_end_date' => '2027-06-30',
        ];
    }
}
