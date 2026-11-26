<?php

namespace App\Shipbuilding\Http\Requests;

use App\Shipbuilding\Models\Wps;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** What a welding certificate covers, as stated on it. */
class WelderScopeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'standard' => ['required', 'string', 'max:50'],
            'process' => ['required', Rule::in(Wps::PROCESSES)],
            'joint_type' => ['required', Rule::in(Wps::JOINT_TYPES)],
            'material_group' => ['required', 'string', 'max:10', 'regex:/^\d+(\.\d+)?$/'],
            'thickness_min_mm' => ['required', 'numeric', 'gt:0', 'max:500'],
            'thickness_max_mm' => ['required', 'numeric', 'gt:0', 'max:500', function (string $attribute, mixed $value, \Closure $fail) {
                $low = $this->input('thickness_min_mm');
                if (is_numeric($low) && is_numeric($value) && (float) $value < (float) $low) {
                    $fail(__('The thickness range ends below where it starts.'));
                }
            }],
            'outside_diameter_min_mm' => ['nullable', 'numeric', 'gt:0', 'max:5000'],
            'positions' => ['required', 'array', 'min:1'],
            'positions.*' => ['string', Rule::in(Wps::POSITIONS)],
        ];
    }
}
