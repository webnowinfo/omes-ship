<?php

namespace App\Shipbuilding\Http\Requests;

use App\Shipbuilding\Models\NdtRequest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A new NDT request: one method, the joints and the length to examine of each. */
class NdtRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $projectId = $this->route('project')?->id;

        return [
            'method' => ['required', Rule::in(NdtRequest::METHODS)],
            'joints' => ['required', 'array', 'min:1', 'max:500'],
            'joints.*.weld_joint_id' => ['required', 'integer', 'distinct', Rule::exists('sb_weld_joints', 'id')->where('project_id', $projectId)->whereNull('deleted_at')],
            'joints.*.extent_mm' => ['nullable', 'numeric', 'gt:0', 'max:999999'],
            'ndt_company_id' => ['nullable', 'integer', Rule::exists('companies', 'id')],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
