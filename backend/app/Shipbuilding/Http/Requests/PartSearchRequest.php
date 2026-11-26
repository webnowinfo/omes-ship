<?php

namespace App\Shipbuilding\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** The part picker's search box. */
class PartSearchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:80'],
        ];
    }
}
