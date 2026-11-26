<?php

namespace Database\Factories\Shipbuilding\Models;

use App\Shipbuilding\Models\HullUnit;
use App\Shipbuilding\Models\Part;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Part> */
class PartFactory extends Factory
{
    protected $model = Part::class;

    public function definition(): array
    {
        return [
            'hull_unit_id' => HullUnit::factory(),
            'project_id' => fn (array $a) => HullUnit::find($a['hull_unit_id'])->project_id,
            'part_no' => fake()->unique()->bothify('###-##-###'),
            'part_type' => 'plate',
            'thickness_mm' => 12,
            'net_weight_kg' => 500,
            'quantity' => 1,
            'status' => 'planned',
        ];
    }
}
