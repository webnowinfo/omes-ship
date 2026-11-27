<?php

namespace App\Shipbuilding\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * One result of a test: the value as found; `passed` only for text items,
 * where the tester judges it.
 */
class TestResultRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'value' => ['nullable', 'max:500'],
            'passed' => ['nullable', 'boolean'],
            'comment' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
