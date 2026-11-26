<?php

namespace Database\Factories\Shipbuilding\Models;

use App\Models\Material;
use App\Shipbuilding\Models\Nest;
use App\Shipbuilding\Models\Project;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Nest> */
class NestFactory extends Factory
{
    protected $model = Nest::class;

    public function definition(): array
    {
        return [
            'project_id' => Project::factory(),
            'nest_no' => fake()->unique()->bothify('N-####'),
            'material_id' => Material::factory(),
            'plate_length_mm' => 10000,
            'plate_width_mm' => 2500,
            'utilisation_pct' => 80,
        ];
    }

    public function released(): static
    {
        return $this->afterCreating(fn (Nest $nest) => $nest->forceFill(['status' => 'released', 'released_at' => now()])->save());
    }
}
