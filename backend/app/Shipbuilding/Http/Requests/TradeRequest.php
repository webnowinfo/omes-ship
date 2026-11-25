<?php

namespace App\Shipbuilding\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Create or update a trade. Access is the `shipbuilding` tab (route middleware). */
class TradeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            // Soft-deleted rows don't block a code (SoftDeleteAwarePresenceVerifier).
            'code' => ['required', 'string', 'max:50', Rule::unique('sb_trades', 'code')->ignore($this->route('trade'))],
            'name' => ['required', 'string', 'max:255'],
            'is_active' => ['boolean'],
        ];
    }
}
