<?php

namespace App\Shipbuilding\Http\Requests;

use App\Shipbuilding\Models\Project;
use App\Support\CurrencyRegistry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Create or update a project. Access is the `shipbuilding` tab. */
class ProjectRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->filled('currency')) {
            $this->merge(['currency' => strtoupper(trim((string) $this->input('currency')))]);
        }
    }

    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:50', Rule::unique('sb_projects', 'code')->ignore($this->route('project'))],
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::in(Project::TYPES)],
            'vessel_id' => ['required', 'integer', Rule::exists('sb_vessels', 'id')],
            'customer_id' => ['nullable', 'integer', Rule::exists('customers', 'id')],
            'series_code' => ['nullable', 'string', 'max:50'],
            'status' => ['required', Rule::in(Project::STATUSES)],
            'contract_signed_at' => ['nullable', 'date_format:Y-m-d'],
            'planned_start_date' => ['required', 'date_format:Y-m-d'],
            'planned_end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:planned_start_date'],
            'budget_hours' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'contract_value' => ['nullable', 'numeric', 'min:0', 'max:99999999999999'],
            'currency' => ['nullable', 'required_with:contract_value', Rule::in(CurrencyRegistry::codes())],
            'project_manager_id' => ['nullable', 'integer', Rule::exists('users', 'id')],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
