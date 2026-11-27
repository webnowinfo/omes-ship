<?php

namespace App\Shipbuilding\Models;

use App\Casts\CalendarDate;
use App\Models\Concerns\HasTenant;
use App\Models\Concerns\SoftDeletesWithAudit;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One newbuild, repair or conversion contract on a vessel. */
class Project extends Model
{
    use HasFactory;
    use HasTenant;
    use SoftDeletesWithAudit;

    public const TYPES = ['newbuild', 'repair', 'conversion'];

    public const STATUSES = ['planning', 'active', 'on_hold', 'completed', 'cancelled'];

    protected $table = 'sb_projects';

    protected $fillable = [
        'code', 'name', 'type', 'vessel_id', 'customer_id', 'series_code', 'status', 'contract_signed_at',
        'planned_start_date', 'planned_end_date', 'budget_hours', 'contract_value', 'currency', 'project_manager_id', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'contract_signed_at' => CalendarDate::class,
            'planned_start_date' => CalendarDate::class,
            'planned_end_date' => CalendarDate::class,
            'budget_hours' => 'decimal:1',
            'contract_value' => 'decimal:2',
        ];
    }

    /** Milestones and work packages go with their project into the trash and back. */
    public function softDeleteCascades(): array
    {
        return [
            [Milestone::class, 'project_id'], [WorkPackage::class, 'project_id'], [FacilityReservation::class, 'project_id'],
            [HullUnit::class, 'project_id'], [Nest::class, 'project_id'], [Drawing::class, 'project_id'], [NdtRequest::class, 'project_id'], [InspectionRequest::class, 'project_id'], [ProjectMember::class, 'project_id'],
            [Zone::class, 'project_id'], [ShipSystem::class, 'project_id'], [Equipment::class, 'project_id'],
        ];
    }

    public function workPackages(): HasMany
    {
        return $this->hasMany(WorkPackage::class);
    }

    public function snapshots(): HasMany
    {
        return $this->hasMany(ProgressSnapshot::class);
    }

    public function vessel(): BelongsTo
    {
        return $this->belongsTo(Vessel::class)->withTrashed();
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function projectManager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'project_manager_id');
    }

    /**
     * Unordered on purpose: aggregates run over this relation (sum of payment
     * shares, last sort order), and PostgreSQL rejects an ORDER BY next to an
     * aggregate. Lists order it where they load it.
     */
    public function milestones(): HasMany
    {
        return $this->hasMany(Milestone::class);
    }
}
