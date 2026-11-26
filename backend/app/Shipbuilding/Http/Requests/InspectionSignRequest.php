<?php

namespace App\Shipbuilding\Http\Requests;

use App\Shipbuilding\Models\InspectionRequest;
use App\Shipbuilding\Models\ItpItem;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A party's signed result of an inspection; a rejection says why. */
class InspectionSignRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'party' => ['required', Rule::in(ItpItem::PARTIES)],
            'result' => ['required', Rule::in(InspectionRequest::RESULTS)],
            'comments' => ['nullable', 'required_if:result,rejected', 'required_if:result,accepted_with_comments', 'string', 'max:2000'],
        ];
    }
}
