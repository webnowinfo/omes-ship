<?php

namespace App\Shipbuilding\Models;

use App\Casts\CalendarDate;
use App\Models\Concerns\HasTenant;
use App\Models\Concerns\SoftDeletesWithAudit;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A project milestone: contract, steel cutting, keel laying, launching, sea
 * trials, delivery, or one of the yard's own. Planned is the baseline,
 * forecast the current expectation, actual what happened.
 */
class Milestone extends Model
{
    use HasFactory;
    use HasTenant;
    use SoftDeletesWithAudit;

    public const TYPES = ['contract', 'steel_cutting', 'keel_laying', 'launching', 'sea_trials', 'delivery', 'custom'];

    /** Default names, in the order a newbuild reaches them. */
    public const DEFAULT_NAMES = [
        'contract' => 'Contract signing',
        'steel_cutting' => 'Steel cutting',
        'keel_laying' => 'Keel laying',
        'launching' => 'Launching',
        'sea_trials' => 'Sea trials',
        'delivery' => 'Delivery',
    ];

    protected $table = 'sb_milestones';

    protected $fillable = [
        'project_id', 'type', 'name', 'planned_date', 'forecast_date', 'actual_date',
        'is_contractual', 'payment_pct', 'invoiced_at', 'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'planned_date' => CalendarDate::class,
            'forecast_date' => CalendarDate::class,
            'actual_date' => CalendarDate::class,
            'invoiced_at' => CalendarDate::class,
            'is_contractual' => 'boolean',
            'payment_pct' => 'decimal:2',
            'sort_order' => 'integer',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * Days late against plan: actual (when reached) or forecast, minus planned.
     * Positive = late, negative = early, null = nothing to compare.
     */
    public function slipDays(): ?int
    {
        $against = $this->actual_date ?? $this->forecast_date;

        if (! $this->planned_date instanceof CarbonInterface || ! $against instanceof CarbonInterface) {
            return null;
        }

        return (int) $this->planned_date->copy()->startOfDay()->diffInDays($against->copy()->startOfDay(), false);
    }
}
