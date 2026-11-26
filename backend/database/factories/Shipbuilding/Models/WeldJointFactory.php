<?php

namespace Database\Factories\Shipbuilding\Models;

use App\Shipbuilding\Models\HullUnit;
use App\Shipbuilding\Models\WeldJoint;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<WeldJoint> */
class WeldJointFactory extends Factory
{
    protected $model = WeldJoint::class;

    public function definition(): array
    {
        return [
            'hull_unit_id' => HullUnit::factory(),
            'project_id' => fn (array $a) => HullUnit::find($a['hull_unit_id'])->project_id,
            'joint_no' => fake()->unique()->bothify('W-###-##'),
            'joint_type' => 'BW',
            'material_group' => '1.2',
            'thickness_mm' => 12,
            'length_mm' => 6000,
            'position' => 'PA',
            'ndt_requirements' => [['method' => 'UT', 'extent_pct' => 10], ['method' => 'VT', 'extent_pct' => 100]],
        ];
    }
}
