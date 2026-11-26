<?php

namespace App\Shipbuilding\Http\Requests;

use App\Shipbuilding\Models\Pqr;
use App\Shipbuilding\Models\Wps;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A procedure qualification record. */
class PqrRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        /** @var Pqr|null $pqr */
        $pqr = $this->route('pqr');

        return [
            'code' => ['required', 'string', 'max:50', Rule::unique('sb_pqrs', 'code')->ignore($pqr)],
            'standard' => ['required', 'string', 'max:50'],
            'process' => ['nullable', Rule::in(Wps::PROCESSES)],
            'joint_type' => ['nullable', Rule::in(Wps::JOINT_TYPES)],
            'material_group' => ['nullable', 'string', 'max:10', 'regex:/^\d+(\.\d+)?$/'],
            'thickness_mm' => ['nullable', 'numeric', 'gt:0', 'max:500'],
            'tested_at' => ['nullable', 'date', 'before_or_equal:today'],
            'witnessed_by' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
