<?php

namespace App\Shipbuilding\Models;

use App\Casts\CalendarDate;
use App\Models\Concerns\HasTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A project's cumulative planned, earned and actual hours as recorded in one
 * week. Written by `shipbuilding:snapshot-progress`; the S-curve's history.
 */
class ProgressSnapshot extends Model
{
    use HasTenant;

    protected $table = 'sb_progress_snapshots';

    protected $fillable = ['project_id', 'week_start', 'budget_hours', 'planned_hours', 'earned_hours', 'actual_hours', 'steel_erected_t'];

    protected function casts(): array
    {
        return [
            'week_start' => CalendarDate::class,
            'budget_hours' => 'decimal:1',
            'planned_hours' => 'decimal:1',
            'earned_hours' => 'decimal:1',
            'actual_hours' => 'decimal:1',
            'steel_erected_t' => 'decimal:3',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
