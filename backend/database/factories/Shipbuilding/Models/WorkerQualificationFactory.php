<?php

namespace Database\Factories\Shipbuilding\Models;

use App\Models\Worker;
use App\Shipbuilding\Models\QualificationType;
use App\Shipbuilding\Models\WorkerQualification;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<WorkerQualification> */
class WorkerQualificationFactory extends Factory
{
    protected $model = WorkerQualification::class;

    public function definition(): array
    {
        return [
            'worker_id' => Worker::factory(),
            'qualification_type_id' => QualificationType::factory(),
            'certificate_no' => fake()->bothify('CERT-#####'),
            'issued_by' => 'DNV',
            'issued_at' => now()->subYear()->toDateString(),
            'expires_at' => now()->addYear()->toDateString(),
        ];
    }
}
