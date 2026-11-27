<?php

namespace Database\Factories\Shipbuilding\Models;

use App\Shipbuilding\Models\Equipment;
use App\Shipbuilding\Models\Project;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Equipment> */
class EquipmentFactory extends Factory
{
    protected $model = Equipment::class;

    public function definition(): array
    {
        return ['project_id' => Project::factory(), 'tag_no' => fake()->unique()->bothify('P-###-##'), 'name' => fake()->words(3, true), 'status' => 'ordered'];
    }
}
