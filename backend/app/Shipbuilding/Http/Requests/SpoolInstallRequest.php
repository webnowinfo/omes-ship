<?php

namespace App\Shipbuilding\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** At the spool station: the scanned zone the spool is installed in. */
class SpoolInstallRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'zone' => ['required', 'string', 'max:40'],
        ];
    }
}
