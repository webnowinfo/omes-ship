<?php

namespace App\Shipbuilding\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** The new time of a postponed inspection (the notice period applies again). */
class InspectionPostponeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'requested_for' => ['required', 'date', 'after:now'],
        ];
    }
}
