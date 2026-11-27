<?php

namespace App\Shipbuilding\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** One step on a punch item: clear (with what was done), verify, reject (why), close. */
class PunchStepRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'step' => ['required', Rule::in(['clear', 'verify', 'reject', 'close', 'agree'])],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
