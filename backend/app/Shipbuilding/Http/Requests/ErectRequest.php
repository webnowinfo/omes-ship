<?php

namespace App\Shipbuilding\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Mark an erection unit erected, now or at the moment it was landed. */
class ErectRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'erected_at' => ['nullable', 'date', 'before_or_equal:now'],
        ];
    }
}
