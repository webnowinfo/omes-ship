<?php

namespace App\Shipbuilding\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** The total-station export pasted as text: `name;nominal;measured;tol-;tol+` per line. */
class DimensionalImportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'csv' => ['required', 'string', 'max:200000'],
        ];
    }
}
