<?php

namespace App\Shipbuilding\Models;

use App\Models\Concerns\HasTenant;
use App\Models\Concerns\SoftDeletesWithAudit;
use App\Models\Tool;
use App\Models\Worker;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A dimensional check of a hull unit at a stage (panel, block, before and
 * after erection): measured points against nominal and tolerance. Open until
 * completed; its result is then derived — rejected if any point is out.
 */
class DimensionalCheck extends Model
{
    use HasFactory;
    use HasTenant;
    use SoftDeletesWithAudit;

    public const STAGES = ['panel', 'block', 'pre_erection', 'erected'];

    protected $table = 'sb_dimensional_checks';

    protected $fillable = ['project_id', 'hull_unit_id', 'stage', 'measured_at', 'measured_by_worker_id', 'tool_id', 'report_ref', 'notes'];

    protected function casts(): array
    {
        return ['measured_at' => 'datetime', 'completed_at' => 'datetime'];
    }

    public function softDeleteCascades(): array
    {
        return [[DimensionalPoint::class, 'dimensional_check_id']];
    }

    public function hullUnit(): BelongsTo
    {
        return $this->belongsTo(HullUnit::class)->withTrashed();
    }

    public function measuredBy(): BelongsTo
    {
        return $this->belongsTo(Worker::class, 'measured_by_worker_id');
    }

    public function tool(): BelongsTo
    {
        return $this->belongsTo(Tool::class);
    }

    public function points(): HasMany
    {
        return $this->hasMany(DimensionalPoint::class)->orderBy('id');
    }

    public function isOpen(): bool
    {
        return $this->completed_at === null;
    }
}
