<?php

namespace App\Shipbuilding\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** One measured point: nominal, measured and the tolerance either side (magnitudes). */
class DimensionalPointRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:80'],
            'nominal_mm' => ['required', 'numeric', 'between:-9999999,9999999'],
            'measured_mm' => ['required', 'numeric', 'between:-9999999,9999999'],
            'tolerance_minus_mm' => ['required', 'numeric', 'min:0', 'max:9999'],
            'tolerance_plus_mm' => ['required', 'numeric', 'min:0', 'max:9999'],
        ];
    }
}
