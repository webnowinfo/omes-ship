<?php

namespace App\Shipbuilding\Http\Requests;

use App\Models\Worker;
use App\Shipbuilding\Models\NdtRequest;
use App\Shipbuilding\Models\NdtResult;
use App\Shipbuilding\Services\NdtService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * One NDT result. A rejection names the ISO 6520-1 imperfection; the
 * inspector's qualification for the method is checked here (and again when
 * the result is written).
 */
class NdtResultRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'weld_joint_id' => ['required', 'integer', Rule::exists('sb_weld_joints', 'id')],
            'inspector_worker_id' => ['required', 'integer', Rule::exists('workers', 'id')],
            'result' => ['required', Rule::in(NdtResult::RESULTS)],
            'defect_code' => ['nullable', 'required_if:result,rejected', 'string', 'max:10', 'regex:/^\d{3,4}$/'],
            'defect_position_mm' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'defect_length_mm' => ['nullable', 'numeric', 'gt:0', 'max:999999'],
            'report_no' => ['nullable', 'string', 'max:50'],
            'examined_at' => ['nullable', 'date', 'before_or_equal:now'],
        ];
    }

    public function messages(): array
    {
        return [
            'defect_code.required_if' => __('A rejection names the imperfection (ISO 6520-1 number, e.g. 2011 porosity, 401 lack of fusion).'),
            'defect_code.regex' => __('The imperfection is an ISO 6520-1 number, e.g. 2011 or 401.'),
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->has('inspector_worker_id') || ! $this->filled('inspector_worker_id')) {
                return;
            }
            /** @var NdtRequest $request */
            $request = $this->route('ndt_request');
            $at = $this->filled('examined_at') ? Carbon::parse($this->input('examined_at')) : now();
            [, $why] = app(NdtService::class)->inspectorQualification(Worker::findOrFail($this->integer('inspector_worker_id')), $request->method, $at);
            if ($why) {
                $validator->errors()->add('inspector_worker_id', $why);
            }
        }];
    }
}
