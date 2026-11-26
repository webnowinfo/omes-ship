<?php

namespace App\Shipbuilding\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** One trade's share of a work package's budget; each trade once per package. */
class TradeHoursRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $package = $this->route('work_package');

        return [
            'trade_id' => [
                'required', 'integer', Rule::exists('sb_trades', 'id'),
                Rule::unique('sb_work_package_trade_hours', 'trade_id')
                    ->where('work_package_id', $package?->id)
                    ->ignore($this->route('trade_hours')),
            ],
            'budget_hours' => ['required', 'numeric', 'min:0', 'max:9999999'],
        ];
    }

    public function messages(): array
    {
        return ['trade_id.unique' => __('This trade already has hours on this package. Edit that line instead.')];
    }
}
