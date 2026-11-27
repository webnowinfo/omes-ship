<?php

namespace App\Shipbuilding\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Plan a test: a system of the project and an active procedure. */
class SystemTestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $projectId = $this->route('project')?->id;

        return [
            'system_id' => ['required', 'integer', Rule::exists('sb_systems', 'id')->where('project_id', $projectId)->whereNull('deleted_at')],
            'test_procedure_id' => ['required', 'integer', Rule::exists('sb_test_procedures', 'id')->where('is_active', true)->whereNull('deleted_at')],
            'planned_at' => ['nullable', 'date'],
        ];
    }
}
