<?php

namespace App\Shipbuilding\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Move an erection unit one place earlier (-1) or later (1) on its berth. */
class ErectionMoveRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'direction' => ['required', 'integer', Rule::in([-1, 1])],
        ];
    }
}
