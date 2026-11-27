<?php

namespace App\Shipbuilding\Http\Requests;

use App\Shipbuilding\Models\TestProcedureItem;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** One check of a procedure. Limits only for numbers; min not above max. */
class TestProcedureItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:99999'],
            'description' => ['required', 'string', 'max:500'],
            'acceptance_criteria' => ['nullable', 'string', 'max:500'],
            'value_type' => ['required', Rule::in(TestProcedureItem::VALUE_TYPES)],
            'unit' => ['nullable', 'string', 'max:20'],
            'min' => ['nullable', 'numeric', 'prohibited_unless:value_type,number'],
            'max' => ['nullable', 'numeric', 'prohibited_unless:value_type,number'],
            'witness_owner' => ['boolean'],
            'witness_class' => ['boolean'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if (is_numeric($this->input('min')) && is_numeric($this->input('max')) && (float) $this->input('min') > (float) $this->input('max')) {
                $validator->errors()->add('max', __('The upper limit must not be below the lower limit.'));
            }
        }];
    }
}
