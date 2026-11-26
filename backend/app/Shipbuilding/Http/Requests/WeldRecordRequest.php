<?php

namespace App\Shipbuilding\Http\Requests;

use App\Models\MaterialLot;
use App\Models\Worker;
use App\Shipbuilding\Models\WeldJoint;
use App\Shipbuilding\Models\Wps;
use App\Shipbuilding\Services\WeldRecordService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * A weld record. Beyond the field rules, the qualification check of
 * WeldRecordService runs here, so a refused weld is a 422 that names the
 * field and the reason (the service repeats it when it writes).
 */
class WeldRecordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'worker_id' => ['required', 'integer', Rule::exists('workers', 'id')],
            'wps_id' => ['required', 'integer', Rule::exists('sb_wps', 'id')],
            'consumable_lot' => ['nullable', 'string', 'max:100', Rule::exists('material_lots', 'lot_number')],
            'work_order_id' => ['nullable', 'integer', Rule::exists('work_orders', 'id')],
            'welded_at' => ['nullable', 'date', 'before_or_equal:now'],
            'length_mm' => ['nullable', 'numeric', 'gt:0', 'max:999999'],
            'preheat_measured_c' => ['nullable', 'integer', 'between:-50,600'],
        ];
    }

    public function messages(): array
    {
        return ['consumable_lot.exists' => __('No lot ":value".', ['value' => $this->input('consumable_lot')])];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            /** @var WeldJoint $joint */
            $joint = $this->route('weld_joint');
            $lot = filled($this->input('consumable_lot')) ? MaterialLot::where('lot_number', trim($this->input('consumable_lot')))->first() : null;
            $check = app(WeldRecordService::class)->check(
                $joint, Worker::findOrFail($this->integer('worker_id')), Wps::find($this->integer('wps_id')), $lot,
                $this->filled('preheat_measured_c') ? $this->integer('preheat_measured_c') : null,
            );
            foreach ($check['problems'] as $field => $messages) {
                foreach ($messages as $message) {
                    $validator->errors()->add($field, $message);
                }
            }
        }];
    }
}
