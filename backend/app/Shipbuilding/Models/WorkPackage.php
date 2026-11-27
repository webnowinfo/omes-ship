<?php

namespace App\Shipbuilding\Models;

use App\Models\Company;
use App\Models\Concerns\HasTenant;
use App\Models\Concerns\SoftDeletesWithAudit;
use App\Models\WorkOrder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A unit of project work — "assemble block B210", "pull cables in the engine
 * room" — executed as an ordinary work order. This model carries only what the
 * work order cannot: project, stage, discipline, budget and progress.
 */
class WorkPackage extends Model
{
    use HasFactory;
    use HasTenant;
    use SoftDeletesWithAudit;

    public const STAGES = ['fabrication', 'sub_assembly', 'block_assembly', 'pre_outfitting', 'erection', 'outfitting', 'painting', 'testing', 'other'];

    public const DISCIPLINES = ['hull', 'machinery', 'piping', 'electrical', 'hvac', 'accommodation', 'painting', 'other'];

    /** Display names — the same words the pages use (components/shipbuilding/labels.js). */
    public const STAGE_LABELS = [
        'fabrication' => 'Fabrication', 'sub_assembly' => 'Sub-assembly', 'block_assembly' => 'Block assembly',
        'pre_outfitting' => 'Pre-outfitting', 'erection' => 'Erection', 'outfitting' => 'Outfitting',
        'painting' => 'Painting', 'testing' => 'Testing', 'other' => 'Other',
    ];

    public const DISCIPLINE_LABELS = [
        'hull' => 'Hull', 'machinery' => 'Machinery', 'piping' => 'Piping', 'electrical' => 'Electrical',
        'hvac' => 'HVAC', 'accommodation' => 'Accommodation', 'painting' => 'Painting', 'other' => 'Other',
    ];

    public const PROGRESS_METHODS = ['manual', 'steps', 'milestone', 'quantity'];

    public const QUANTITY_UNITS = ['t', 'm', 'pcs', 'm2'];

    protected $table = 'sb_work_packages';

    protected $fillable = [
        'work_order_id', 'project_id', 'hull_unit_id', 'stage', 'discipline', 'contractor_company_id', 'budget_hours', 'steel_weight_t',
        'progress_method', 'progress_pct', 'quantity_unit', 'planned_quantity', 'done_quantity', 'actual_start_at', 'actual_finish_at',
        'quantity_source', 'quantity_auto_planned', 'zone_id', 'system_id',
    ];

    protected function casts(): array
    {
        return [
            'budget_hours' => 'decimal:1',
            'steel_weight_t' => 'decimal:3',
            'progress_pct' => 'decimal:2',
            'planned_quantity' => 'decimal:3',
            'done_quantity' => 'decimal:3',
            'quantity_auto_planned' => 'boolean',
            'actual_start_at' => 'datetime',
            'actual_finish_at' => 'datetime',
        ];
    }

    /** Its dependency links go with it into the trash and back. */
    public function softDeleteCascades(): array
    {
        return [
            [WpDependency::class, 'predecessor_id'],
            [WpDependency::class, 'successor_id'],
            [WorkPackageTradeHours::class, 'work_package_id'],
        ];
    }

    public function tradeHours(): HasMany
    {
        return $this->hasMany(WorkPackageTradeHours::class);
    }

    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class)->withTrashed();
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function hullUnit(): BelongsTo
    {
        return $this->belongsTo(HullUnit::class)->withTrashed();
    }

    public function contractor(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'contractor_company_id');
    }

    /** Links where this package is the successor: what it waits for. */
    public function predecessorLinks(): HasMany
    {
        return $this->hasMany(WpDependency::class, 'successor_id');
    }

    /** Links where this package is the predecessor: what waits for it. */
    public function successorLinks(): HasMany
    {
        return $this->hasMany(WpDependency::class, 'predecessor_id');
    }
}
