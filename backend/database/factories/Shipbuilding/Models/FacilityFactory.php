<?php

namespace Database\Factories\Shipbuilding\Models;

use App\Shipbuilding\Models\Facility;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Facility> */
class FacilityFactory extends Factory
{
    protected $model = Facility::class;

    public function definition(): array
    {
        return [
            'code' => fake()->unique()->bothify('FAC-###'),
            'name' => fake()->words(2, true),
            'kind' => 'building_berth',
            'max_length_m' => 120,
            'max_beam_m' => 22,
            'max_draft_m' => 7,
            'is_active' => true,
        ];
    }
}
