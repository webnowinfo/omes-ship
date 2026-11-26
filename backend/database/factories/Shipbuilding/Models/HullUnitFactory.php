<?php

namespace Database\Factories\Shipbuilding\Models;

use App\Shipbuilding\Models\HullUnit;
use App\Shipbuilding\Models\Project;
use App\Shipbuilding\Models\UnitLevel;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A hull unit with its materialised path set the way HullUnitService sets it.
 *
 * @extends Factory<HullUnit>
 */
class HullUnitFactory extends Factory
{
    protected $model = HullUnit::class;

    public function definition(): array
    {
        return [
            'project_id' => Project::factory(),
            'level_id' => UnitLevel::factory(),
            'code' => fake()->unique()->bothify('B###'),
            'status' => 'planned',
            'path' => '/',
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (HullUnit $unit) {
            $parentPath = $unit->parent_id ? HullUnit::find($unit->parent_id)->path : '/';
            $unit->update(['path' => $parentPath.$unit->id.'/']);
        });
    }

    public function under(HullUnit $parent): static
    {
        return $this->state(['project_id' => $parent->project_id, 'parent_id' => $parent->id]);
    }
}
