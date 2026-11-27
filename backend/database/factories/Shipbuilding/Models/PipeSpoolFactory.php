<?php

namespace Database\Factories\Shipbuilding\Models;

use App\Shipbuilding\Models\PipeSpool;
use App\Shipbuilding\Models\Project;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<PipeSpool> */
class PipeSpoolFactory extends Factory
{
    protected $model = PipeSpool::class;

    public function definition(): array
    {
        return ['project_id' => Project::factory(), 'spool_no' => fake()->unique()->bothify('###-FO-###-S##'), 'nominal_diameter' => 'DN80'];
    }
}
