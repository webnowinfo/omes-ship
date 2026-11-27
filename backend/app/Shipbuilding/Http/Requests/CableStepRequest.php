<?php

namespace App\Shipbuilding\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * One step on a cable: `pull` with the metres pulled, `terminate` with the
 * end, `test` with the insulation resistance (MΩ), `connect`.
 */
class CableStepRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'step' => ['required', Rule::in(['pull', 'terminate', 'test', 'connect'])],
            'pulled_length_m' => ['exclude_unless:step,pull', 'required', 'numeric', 'gt:0', 'max:99999'],
            'end' => ['exclude_unless:step,terminate', 'required', Rule::in(['from', 'to'])],
            'insulation_resistance_mohm' => ['exclude_unless:step,test', 'required', 'numeric', 'min:0', 'max:99999999'],
        ];
    }
}
