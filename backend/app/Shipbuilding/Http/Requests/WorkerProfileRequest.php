<?php

namespace App\Shipbuilding\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A worker's shipyard profile: trade, subcontractor, badge. */
class WorkerProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $worker = $this->route('worker');

        return [
            'trade_id' => ['nullable', 'integer', Rule::exists('sb_trades', 'id')],
            'contractor_company_id' => ['nullable', 'integer', Rule::exists('companies', 'id')],
            'badge_no' => [
                'nullable', 'string', 'max:50',
                Rule::unique('sb_worker_profiles', 'badge_no')->ignore($worker?->id, 'worker_id'),
            ],
        ];
    }
}
