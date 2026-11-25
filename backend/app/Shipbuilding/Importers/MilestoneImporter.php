<?php

namespace App\Shipbuilding\Importers;

use App\Shipbuilding\Models\Milestone;
use App\Shipbuilding\Models\Project;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

/**
 * Project milestones. A standard milestone (keel laying, launching, …) is
 * identified by project and type; a custom one by project and name.
 */
class MilestoneImporter extends ShipbuildingImporter
{
    public function key(): string
    {
        return 'sb_milestones';
    }

    public function label(): string
    {
        return __('Milestones (shipbuilding)');
    }

    public function description(): string
    {
        return __('Project milestones with planned, forecast and actual dates and payment shares. Standard milestones are matched by project and type, custom ones by project and name.');
    }

    public function fields(): array
    {
        return [
            'project' => ['label' => __('Project'), 'required' => true, 'type' => 'text', 'description' => __('Code of an existing project.'), 'aliases' => ['project code', 'project no']],
            'type' => ['label' => __('Type'), 'required' => true, 'type' => 'text', 'description' => __('contract, steel_cutting, keel_laying, launching, sea_trials, delivery or custom.'), 'aliases' => ['milestone', 'milestone type']],
            'name' => ['label' => __('Name'), 'required' => false, 'type' => 'text', 'description' => __('Required for custom milestones; defaults to the standard name.')],
            'planned_date' => ['label' => __('Planned'), 'required' => false, 'type' => 'date', 'aliases' => ['planned', 'baseline']],
            'forecast_date' => ['label' => __('Forecast'), 'required' => false, 'type' => 'date', 'aliases' => ['forecast', 'expected']],
            'actual_date' => ['label' => __('Actual'), 'required' => false, 'type' => 'date', 'aliases' => ['actual', 'achieved']],
            'is_contractual' => ['label' => __('Contractual date'), 'required' => false, 'type' => 'bool', 'aliases' => ['contractual']],
            'payment_pct' => ['label' => __('Payment share (%)'), 'required' => false, 'type' => 'number', 'aliases' => ['payment', 'instalment', 'payment %']],
            'invoiced_at' => ['label' => __('Invoiced on'), 'required' => false, 'type' => 'date', 'aliases' => ['invoiced', 'invoice date']],
            'sort_order' => ['label' => __('Order'), 'required' => false, 'type' => 'integer', 'aliases' => ['order', 'sequence']],
        ];
    }

    public function sample(): array
    {
        return [
            'headers' => ['project', 'type', 'name', 'planned_date', 'forecast_date', 'actual_date', 'is_contractual', 'payment_pct'],
            'rows' => [
                ['NB-118', 'steel_cutting', '', '2026-02-02', '', '2026-02-04', 'no', '20'],
                ['NB-118', 'launching', '', '2026-11-20', '2026-12-04', '', 'no', '20'],
                ['NB-118', 'custom', 'Main engine on board', '2026-12-15', '', '', 'no', ''],
            ],
        ];
    }

    protected function rowRules(): array
    {
        return [
            'project' => ['required', 'string'],
            'type' => ['required', Rule::in(Milestone::TYPES)],
            'name' => ['nullable', 'string', 'max:255', 'required_if:type,custom'],
            'planned_date' => ['nullable', 'date_format:Y-m-d'],
            'forecast_date' => ['nullable', 'date_format:Y-m-d'],
            'actual_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'payment_pct' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'invoiced_at' => ['nullable', 'date_format:Y-m-d'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ];
    }

    protected function find(array $row): ?Model
    {
        $project = Project::where('code', $row['project'])->first();
        if (! $project) {
            return null; // reported by write()
        }

        return $project->milestones()
            ->when($row['type'] === 'custom',
                fn ($q) => $q->where('type', 'custom')->where('name', $row['name']),
                fn ($q) => $q->where('type', $row['type']))
            ->first();
    }

    protected function write(array $row, ?Model $existing): void
    {
        $project = Project::where('code', $row['project'])->first()
            ?? $this->fail('project', __('No project ":value".', ['value' => $row['project']]));

        if (isset($row['payment_pct'])) {
            $others = (float) $project->milestones()->when($existing, fn ($q) => $q->whereKeyNot($existing->getKey()))->sum('payment_pct');
            if ($others + (float) $row['payment_pct'] > 100.0001) {
                $this->fail('payment_pct', __('Payment shares of this project would add up to :total %, more than 100 %.', ['total' => $others + (float) $row['payment_pct']]));
            }
        }

        $data = $this->present($row, ['type', 'name', 'planned_date', 'forecast_date', 'actual_date', 'is_contractual', 'payment_pct', 'invoiced_at', 'sort_order']);
        $data['name'] ??= $existing?->name ?? __(Milestone::DEFAULT_NAMES[$row['type']] ?? 'Milestone');
        $data['sort_order'] ??= $existing?->sort_order ?? ((int) $project->milestones()->max('sort_order') + 10);

        $existing ? $existing->update($data) : $project->milestones()->create($data);
    }
}
