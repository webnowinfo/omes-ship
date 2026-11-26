<?php

namespace App\Shipbuilding\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** The window a planner page shows: a start date, a number of weeks, a project to highlight. */
class PlannerWindowRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'from' => ['nullable', 'date_format:Y-m-d'],
            'weeks' => ['nullable', 'integer', 'min:2', 'max:104'],
            'project' => ['nullable', 'integer'],
            'hours_per_worker' => ['nullable', 'numeric', 'min:1', 'max:84'],
        ];
    }
}
