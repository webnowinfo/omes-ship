<?php

namespace App\Shipbuilding\Http\Requests;

use App\Shipbuilding\Models\SystemCompletion;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The yard signs a completion stage of a system. */
class CompletionSignRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'stage' => ['required', Rule::in(SystemCompletion::STAGES)],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
