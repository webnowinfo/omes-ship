<?php

namespace App\Shipbuilding\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** One step of a test: ready, start, call witnesses, finish (with a note), retest. */
class SystemTestStepRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'step' => ['required', Rule::in(['ready', 'start', 'witnesses', 'finish', 'retest'])],
            'note' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
