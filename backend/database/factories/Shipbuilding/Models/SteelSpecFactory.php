<?php

namespace Database\Factories\Shipbuilding\Models;

use App\Models\Material;
use App\Shipbuilding\Models\SteelSpec;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<SteelSpec> */
class SteelSpecFactory extends Factory
{
    protected $model = SteelSpec::class;

    public function definition(): array
    {
        return ['material_id' => Material::factory(), 'form' => 'plate', 'grade' => 'AH36', 'thickness_mm' => 12, 'required_certificate' => '3.2'];
    }
}
