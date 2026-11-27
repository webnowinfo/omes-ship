<?php

namespace App\Shipbuilding\Http\Requests;

use App\Shipbuilding\Models\PunchItem;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A punch item of the project. The number is given automatically (PL-0001)
 * when left empty. Status moves through clear / verify / close.
 */
class PunchItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        /** @var PunchItem|null $item */
        $item = $this->route('punch_item');
        $projectId = $item?->project_id ?? $this->route('project')?->id;
        $inProject = fn (string $table) => Rule::exists($table, 'id')->where('project_id', $projectId)->whereNull('deleted_at');

        return [
            'punch_no' => ['nullable', 'string', 'max:40', Rule::unique('sb_punch_items', 'punch_no')->where('project_id', $projectId)->ignore($item)],
            'system_id' => ['nullable', 'integer', $inProject('sb_systems')],
            'zone_id' => ['nullable', 'integer', $inProject('sb_zones')],
            'test_id' => ['nullable', 'integer', $inProject('sb_tests')],
            'category' => ['required', Rule::in(PunchItem::CATEGORIES)],
            'description' => ['required', 'string', 'max:5000'],
            'location' => ['nullable', 'string', 'max:150'],
            'raised_by_party' => ['required', Rule::in(PunchItem::PARTIES)],
            'responsible_trade_id' => ['nullable', 'integer', Rule::exists('sb_trades', 'id')->whereNull('deleted_at')],
            'contractor_company_id' => ['nullable', 'integer', Rule::exists('companies', 'id')],
            'due_date' => ['nullable', 'date_format:Y-m-d'],
        ];
    }
}
