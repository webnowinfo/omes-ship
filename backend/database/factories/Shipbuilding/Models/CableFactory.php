<?php

namespace Database\Factories\Shipbuilding\Models;

use App\Shipbuilding\Models\Cable;
use App\Shipbuilding\Models\Project;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Cable> */
class CableFactory extends Factory
{
    protected $model = Cable::class;

    public function definition(): array
    {
        return [
            'project_id' => Project::factory(), 'cable_no' => fake()->unique()->bothify('C-###-###'), 'cable_type' => 'MGCG 3x2.5',
            'from_location' => 'MSB-1', 'to_location' => 'JB-'.fake()->numberBetween(1, 99), 'design_length_m' => 40,
        ];
    }
}
