<?php

namespace App\Shipbuilding\Http\Requests;

use App\Shipbuilding\Models\Wps;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A WPS revision (a draft; approved revisions are not edited). */
class WpsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        /** @var Wps|null $wps */
        $wps = $this->route('wps');

        return [
            'code' => ['required', 'string', 'max:50'],
            'revision' => ['required', 'string', 'max:10',
                Rule::unique('sb_wps', 'revision')->where('code', (string) $this->input('code'))->ignore($wps)],
            'pqr_id' => ['nullable', 'integer', Rule::exists('sb_pqrs', 'id')->whereNull('deleted_at')],
            'standard' => ['required', 'string', 'max:50'],
            'process' => ['required', Rule::in(Wps::PROCESSES)],
            'joint_type' => ['required', Rule::in(Wps::JOINT_TYPES)],
            'material_group' => ['required', 'string', 'max:10', 'regex:/^\d+(\.\d+)?$/'],
            'thickness_min_mm' => ['required', 'numeric', 'gt:0', 'max:500'],
            'thickness_max_mm' => ['required', 'numeric', 'gt:0', 'max:500', $this->notBelow('thickness_min_mm', 'The thickness range ends below where it starts.')],
            'positions' => ['required', 'array', 'min:1'],
            'positions.*' => ['string', Rule::in(Wps::POSITIONS)],
            'consumable_classification' => ['nullable', 'string', 'max:100'],
            'consumable_material_id' => ['nullable', 'integer', Rule::exists('materials', 'id')],
            'preheat_min_c' => ['nullable', 'integer', 'between:-50,400'],
            'interpass_max_c' => ['nullable', 'integer', 'between:0,600', $this->notBelow('preheat_min_c', 'The interpass maximum is below the preheat minimum.')],
            'heat_input_min' => ['nullable', 'numeric', 'min:0', 'max:20'],
            'heat_input_max' => ['nullable', 'numeric', 'min:0', 'max:20', $this->notBelow('heat_input_min', 'The heat input range ends below where it starts.')],
            'shielding_gas' => ['nullable', 'string', 'max:50'],
            'class_approval' => ['nullable', 'string', 'max:100'],
        ];
    }

    public function messages(): array
    {
        return ['revision.unique' => __('This WPS already has that revision.')];
    }

    /** The upper end of a range may not be below its lower end (when both are given). */
    private function notBelow(string $lowField, string $message): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) use ($lowField, $message) {
            $low = $this->input($lowField);
            if (is_numeric($low) && is_numeric($value) && (float) $value < (float) $low) {
                $fail(__($message));
            }
        };
    }
}
