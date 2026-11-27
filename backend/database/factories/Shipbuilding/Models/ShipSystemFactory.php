<?php

namespace Database\Factories\Shipbuilding\Models;

use App\Shipbuilding\Models\Project;
use App\Shipbuilding\Models\ShipSystem;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ShipSystem> */
class ShipSystemFactory extends Factory
{
    protected $model = ShipSystem::class;

    public function definition(): array
    {
        return ['project_id' => Project::factory(), 'code' => (string) fake()->unique()->numberBetween(100, 999), 'name' => fake()->words(3, true), 'discipline' => 'machinery'];
    }
}
