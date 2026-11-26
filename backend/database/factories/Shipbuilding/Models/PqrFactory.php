<?php

namespace Database\Factories\Shipbuilding\Models;

use App\Shipbuilding\Models\Pqr;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Pqr> */
class PqrFactory extends Factory
{
    protected $model = Pqr::class;

    public function definition(): array
    {
        return [
            'code' => fake()->unique()->bothify('PQR-###'),
            'standard' => 'ISO 15614-1',
            'process' => '135',
            'joint_type' => 'BW',
            'material_group' => '1.2',
            'thickness_mm' => 12,
            'tested_at' => now()->subYear()->toDateString(),
        ];
    }
}
