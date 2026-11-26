<?php

namespace App\Shipbuilding\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** `ids=1,2,3` — the remnants to print labels for, at most 200. */
class RemnantLabelsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $ids = $this->query('ids');
        $this->merge(['ids' => array_values(array_filter(array_map('intval', is_array($ids) ? $ids : explode(',', (string) $ids))))]);
    }

    public function rules(): array
    {
        return [
            'ids' => ['required', 'array', 'min:1', 'max:200'],
            'ids.*' => ['integer', 'min:1'],
        ];
    }
}
