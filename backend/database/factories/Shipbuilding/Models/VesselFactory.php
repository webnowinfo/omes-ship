<?php

namespace Database\Factories\Shipbuilding\Models;

use App\Shipbuilding\Models\Vessel;
use App\Shipbuilding\Models\VesselType;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Vessel> */
class VesselFactory extends Factory
{
    protected $model = Vessel::class;

    public function definition(): array
    {
        return [
            'name' => fake()->unique()->words(2, true),
            'hull_no' => fake()->unique()->bothify('NB-###'),
            'vessel_type_id' => VesselType::factory(),
            'loa_m' => 120.5,
            'beam_m' => 18.2,
            'built_by_us' => true,
        ];
    }
}
