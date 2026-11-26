<?php

namespace Database\Factories\Shipbuilding\Models;

use App\Shipbuilding\Models\UnitLevel;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<UnitLevel> */
class UnitLevelFactory extends Factory
{
    protected $model = UnitLevel::class;

    public function definition(): array
    {
        return ['code' => fake()->unique()->bothify('LVL-##'), 'name' => fake()->unique()->word(), 'depth' => 2, 'is_erection_unit' => false];
    }
}
