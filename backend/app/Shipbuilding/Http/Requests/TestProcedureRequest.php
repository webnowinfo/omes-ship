<?php

namespace App\Shipbuilding\Http\Requests;

use App\Shipbuilding\Models\TestProcedure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A commissioning test procedure: code and revision unique together. */
class TestProcedureRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        /** @var TestProcedure|null $procedure */
        $procedure = $this->route('test_procedure');

        return [
            'code' => ['required', 'string', 'max:40', Rule::unique('sb_test_procedures', 'code')->where('revision', $this->input('revision', 'A'))->ignore($procedure)],
            'revision' => ['required', 'string', 'max:20'],
            'title' => ['required', 'string', 'max:255'],
            'stage' => ['required', Rule::in(TestProcedure::STAGES)],
            'system_kind' => ['nullable', 'string', 'max:100'],
            'itp_item_id' => ['nullable', 'integer', Rule::exists('sb_itp_items', 'id')->whereNull('deleted_at')],
            'is_active' => ['boolean'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
