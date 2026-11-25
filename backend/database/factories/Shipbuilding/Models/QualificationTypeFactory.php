<?php

namespace Database\Factories\Shipbuilding\Models;

use App\Shipbuilding\Models\QualificationType;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<QualificationType> */
class QualificationTypeFactory extends Factory
{
    protected $model = QualificationType::class;

    public function definition(): array
    {
        return [
            'code' => fake()->unique()->bothify('QT-###'),
            'name' => fake()->unique()->words(3, true),
            'category' => QualificationType::CATEGORY_OTHER,
            'default_validity_months' => null,
            'warning_days' => 30,
            'requires_document' => false,
            'is_active' => true,
        ];
    }

    public function requiresDocument(): static
    {
        return $this->state(['requires_document' => true]);
    }
}
