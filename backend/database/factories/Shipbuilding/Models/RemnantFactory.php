<?php

namespace Database\Factories\Shipbuilding\Models;

use App\Models\MaterialLot;
use App\Shipbuilding\Models\Remnant;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Remnant> */
class RemnantFactory extends Factory
{
    protected $model = Remnant::class;

    public function definition(): array
    {
        return [
            'remnant_no' => fake()->unique()->bothify('R-####'),
            'material_lot_id' => MaterialLot::factory(),
            'length_mm' => 4000,
            'width_mm' => 1500,
            'area_m2' => 6,
            'status' => 'available',
        ];
    }
}
