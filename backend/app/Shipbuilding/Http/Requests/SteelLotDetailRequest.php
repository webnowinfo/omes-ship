<?php

namespace App\Shipbuilding\Http\Requests;

use App\Shipbuilding\Models\SteelSpec;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The mill details of one steel lot: heat, certificate, stamp, plate and measured size. */
class SteelLotDetailRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'heat_no' => ['nullable', 'string', 'max:50'],
            'certificate_type' => ['nullable', Rule::in(SteelSpec::CERTIFICATES)],
            'certificate_no' => ['nullable', 'string', 'max:100'],
            'class_stamp' => ['nullable', 'string', 'max:100'],
            'plate_no' => ['nullable', 'string', 'max:50'],
            'actual_thickness_mm' => ['nullable', 'numeric', 'gt:0', 'max:999'],
            'actual_width_mm' => ['nullable', 'numeric', 'gt:0', 'max:99999'],
            'actual_length_mm' => ['nullable', 'numeric', 'gt:0', 'max:99999'],
        ];
    }
}
