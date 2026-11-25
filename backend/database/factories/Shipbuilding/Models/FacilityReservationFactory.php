<?php

namespace Database\Factories\Shipbuilding\Models;

use App\Shipbuilding\Models\Facility;
use App\Shipbuilding\Models\FacilityReservation;
use App\Shipbuilding\Models\Project;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<FacilityReservation> */
class FacilityReservationFactory extends Factory
{
    protected $model = FacilityReservation::class;

    public function definition(): array
    {
        return [
            'facility_id' => Facility::factory(),
            'project_id' => Project::factory(),
            'starts_at' => '2026-03-01 00:00:00',
            'ends_at' => '2026-03-31 23:59:59',
            'status' => 'confirmed',
        ];
    }
}
