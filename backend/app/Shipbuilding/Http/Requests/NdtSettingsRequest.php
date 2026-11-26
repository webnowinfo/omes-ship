<?php

namespace App\Shipbuilding\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** How many further joints a rejected sample adds to the project's NDT (0: no extension). */
class NdtSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'ndt_extension_joints' => ['required', 'integer', 'min:0', 'max:20'],
        ];
    }
}
