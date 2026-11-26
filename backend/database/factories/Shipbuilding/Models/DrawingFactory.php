<?php

namespace Database\Factories\Shipbuilding\Models;

use App\Shipbuilding\Models\Drawing;
use App\Shipbuilding\Models\Project;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Drawing> */
class DrawingFactory extends Factory
{
    protected $model = Drawing::class;

    public function definition(): array
    {
        return [
            'project_id' => Project::factory(),
            'drawing_no' => fake()->unique()->bothify('H-###-##'),
            'revision' => 'A',
            'title' => fake()->words(3, true),
        ];
    }
}
