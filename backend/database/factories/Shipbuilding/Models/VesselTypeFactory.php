<?php

namespace Database\Factories\Shipbuilding\Models;

use App\Shipbuilding\Models\VesselType;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<VesselType> */
class VesselTypeFactory extends Factory
{
    protected $model = VesselType::class;

    public function definition(): array
    {
        return ['code' => fake()->unique()->bothify('VT-###'), 'name' => fake()->unique()->words(2, true), 'is_active' => true];
    }
}
