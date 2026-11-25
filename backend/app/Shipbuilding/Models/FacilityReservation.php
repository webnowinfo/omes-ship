<?php

namespace App\Shipbuilding\Models;

use App\Models\Concerns\HasTenant;
use App\Models\Concerns\SoftDeletesWithAudit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A project's booking of a facility over whole days. Tentative bookings are
 * a planner's sketch and may overlap; confirmed ones are binding; released
 * ones no longer hold anything.
 */
class FacilityReservation extends Model
{
    use HasFactory;
    use HasTenant;
    use SoftDeletesWithAudit;

    public const STATUSES = ['tentative', 'confirmed', 'released'];

    protected $table = 'sb_facility_reservations';

    protected $fillable = [
        'facility_id', 'project_id', 'starts_at', 'ends_at', 'status', 'area_m2', 'load_t', 'purpose', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'area_m2' => 'decimal:2',
            'load_t' => 'decimal:2',
        ];
    }

    public function facility(): BelongsTo
    {
        return $this->belongsTo(Facility::class)->withTrashed();
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class)->withTrashed();
    }

    /** Bookings that still hold the facility (not released) overlapping the given days. */
    public function scopeHolding(Builder $query, string $from, string $to): Builder
    {
        return $query->where('status', '!=', 'released')
            ->where('starts_at', '<=', $to)
            ->where('ends_at', '>=', $from);
    }
}
