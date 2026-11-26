<?php

namespace App\Shipbuilding\Http\Requests;

use App\Shipbuilding\Models\Nest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Place a part on a nest, or change how many of it the nest places. */
class NestPartRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        /** @var Nest $nest */
        $nest = $this->route('nest');

        return [
            'part_id' => ['required', 'integer', Rule::exists('sb_parts', 'id')->where('project_id', $nest->project_id)->whereNull('deleted_at')],
            'quantity' => ['required', 'integer', 'min:1', 'max:100000'],
        ];
    }
}
