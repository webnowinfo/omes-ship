<?php

namespace App\Shipbuilding\Http\Requests;

use App\Shipbuilding\Models\ItpItem;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** One ITP line with each party's involvement (H, W, R, S or none). */
class ItpItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        foreach (ItpItem::PARTIES as $party) {
            if ($this->input($party) === '') {
                $this->merge([$party => null]);
            }
        }
    }

    public function rules(): array
    {
        $involvement = ['nullable', Rule::in(ItpItem::INVOLVEMENTS)];

        return [
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'activity' => ['required', 'string', 'max:255'],
            'reference' => ['nullable', 'string', 'max:255'],
            'acceptance_criteria' => ['nullable', 'string', 'max:255'],
            'yard_qc' => $involvement,
            'owner' => $involvement,
            'class' => $involvement,
            'notice_hours' => ['required', 'integer', 'min:0', 'max:720'],
            'step_name' => ['nullable', 'string', 'max:255'],
        ];
    }

    /** Rules on empty nullable fields do not run, so "nobody has a role" is checked here. */
    public function after(): array
    {
        return [function (\Illuminate\Validation\Validator $validator) {
            if (! $this->input('yard_qc') && ! $this->input('owner') && ! $this->input('class')) {
                $validator->errors()->add('class', __('Give at least one party a role in this item.'));
            }
        }];
    }
}
