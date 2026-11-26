<?php

namespace App\Shipbuilding\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The measured size and storage place of an offcut. */
class RemnantRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'length_mm' => ['required', 'numeric', 'min:1', 'max:99999'],
            'width_mm' => ['required', 'numeric', 'min:1', 'max:99999'],
            'warehouse_id' => ['nullable', 'integer', Rule::exists('warehouses', 'id')],
        ];
    }
}
