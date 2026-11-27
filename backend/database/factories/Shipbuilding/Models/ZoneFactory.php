<?php

namespace Database\Factories\Shipbuilding\Models;

use App\Shipbuilding\Models\Project;
use App\Shipbuilding\Models\Zone;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Zone> */
class ZoneFactory extends Factory
{
    protected $model = Zone::class;

    public function definition(): array
    {
        return ['project_id' => Project::factory(), 'code' => fake()->unique()->bothify('Z-###'), 'name' => fake()->words(2, true), 'kind' => 'zone'];
    }
}
