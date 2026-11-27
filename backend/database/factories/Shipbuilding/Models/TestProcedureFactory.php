<?php

namespace Database\Factories\Shipbuilding\Models;

use App\Shipbuilding\Models\TestProcedure;
use App\Shipbuilding\Models\TestProcedureItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<TestProcedure> */
class TestProcedureFactory extends Factory
{
    protected $model = TestProcedure::class;

    public function definition(): array
    {
        return ['code' => fake()->unique()->bothify('HAT-###'), 'revision' => 'A', 'title' => 'Harbour acceptance test', 'stage' => 'harbour_test', 'is_active' => true];
    }

    /** With a yes/no check, a pressure within 4–6 bar and a text finding. */
    public function withItems(): static
    {
        return $this->afterCreating(function (TestProcedure $p) {
            TestProcedureItem::create(['test_procedure_id' => $p->id, 'sort_order' => 10, 'description' => 'Start the pump from the local panel', 'value_type' => 'boolean']);
            TestProcedureItem::create(['test_procedure_id' => $p->id, 'sort_order' => 20, 'description' => 'Discharge pressure at rated flow', 'value_type' => 'number', 'unit' => 'bar', 'min' => 4, 'max' => 6, 'witness_class' => true]);
            TestProcedureItem::create(['test_procedure_id' => $p->id, 'sort_order' => 30, 'description' => 'Leaks at flanges and glands', 'value_type' => 'text']);
        });
    }
}
