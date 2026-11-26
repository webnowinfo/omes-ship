<?php

namespace Database\Factories\Shipbuilding\Models;

use App\Shipbuilding\Models\Wps;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Wps> */
class WpsFactory extends Factory
{
    protected $model = Wps::class;

    public function definition(): array
    {
        return [
            'code' => fake()->unique()->bothify('WPS-135-##'),
            'revision' => 'A',
            'standard' => 'ISO 15609-1',
            'process' => '135',
            'joint_type' => 'BW',
            'material_group' => '1.2',
            'thickness_min_mm' => 3,
            'thickness_max_mm' => 20,
            'positions' => ['PA', 'PC', 'PF'],
            'class_approval' => 'DNV-WPS-001',
        ];
    }

    public function approved(): static
    {
        return $this->afterCreating(fn (Wps $wps) => $wps->forceFill(['status' => 'approved', 'approved_at' => now()])->save());
    }
}
