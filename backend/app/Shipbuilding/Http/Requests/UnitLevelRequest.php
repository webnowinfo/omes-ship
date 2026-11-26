<?php

namespace App\Shipbuilding\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Create or update a hull breakdown level. */
class UnitLevelRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:50', Rule::unique('sb_unit_levels', 'code')->ignore($this->route('unit_level'))],
            'name' => ['required', 'string', 'max:255'],
            'depth' => ['required', 'integer', 'min:0', 'max:20'],
            'is_erection_unit' => ['boolean'],
        ];
    }
}
