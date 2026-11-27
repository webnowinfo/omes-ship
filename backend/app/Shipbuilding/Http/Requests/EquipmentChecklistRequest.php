<?php

namespace App\Shipbuilding\Http\Requests;

use App\Shipbuilding\Services\EquipmentInstallService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * One item of the installation checklist: foundation, alignment (with the
 * measured values) or connection. `clear` takes the entry back.
 */
class EquipmentChecklistRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'item' => ['required', Rule::in(array_keys(EquipmentInstallService::ITEMS))],
            'value' => [
                Rule::requiredIf(fn () => in_array($this->input('item'), EquipmentInstallService::VALUE_REQUIRED, true) && ! $this->boolean('clear')),
                'nullable', 'string', 'max:500',
            ],
            'clear' => ['boolean'],
        ];
    }
}
