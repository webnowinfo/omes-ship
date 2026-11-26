<?php

namespace App\Shipbuilding\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Which WPS a welder may use on a joint — the weld station asks after the badge scan. */
class WeldOptionsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'worker_id' => ['required', 'integer', Rule::exists('workers', 'id')],
        ];
    }
}
