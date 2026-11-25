<?php

namespace Database\Factories\Shipbuilding\Models;

use App\Shipbuilding\Models\Trade;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Trade> */
class TradeFactory extends Factory
{
    protected $model = Trade::class;

    public function definition(): array
    {
        return [
            'code' => fake()->unique()->bothify('TR-###'),
            'name' => fake()->unique()->jobTitle(),
            'is_active' => true,
        ];
    }
}
