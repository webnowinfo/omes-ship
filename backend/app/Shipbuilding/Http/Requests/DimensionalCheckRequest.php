<?php

namespace App\Shipbuilding\Http\Requests;

use App\Models\Tool;
use App\Shipbuilding\Models\DimensionalCheck;
use App\Shipbuilding\Services\DimensionalService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** A dimensional check; its instrument must be in calibration on the measuring day. */
class DimensionalCheckRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'stage' => ['required', Rule::in(DimensionalCheck::STAGES)],
            'measured_at' => ['required', 'date', 'before_or_equal:now'],
            'measured_by_worker_id' => ['nullable', 'integer', Rule::exists('workers', 'id')],
            'tool_id' => ['nullable', 'integer', Rule::exists('tools', 'id')],
            'report_ref' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if (! $this->filled('tool_id') || $validator->errors()->has('tool_id') || $validator->errors()->has('measured_at')) {
                return;
            }
            $problem = app(DimensionalService::class)->toolProblem(Tool::find($this->integer('tool_id')), Carbon::parse($this->input('measured_at')));
            if ($problem) {
                $validator->errors()->add('tool_id', $problem);
            }
        }];
    }
}
