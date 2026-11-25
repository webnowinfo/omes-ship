<?php

namespace App\Shipbuilding\Models;

use App\Models\Concerns\HasTenant;
use App\Models\Concerns\SoftDeletesWithAudit;
use App\Models\Line;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A dock, berth, slipway, quay, assembly area, crane or shiplift. What a
 * booking is checked against depends on the kind (see the kind groups below).
 */
class Facility extends Model
{
    use HasFactory;
    use HasTenant;
    use SoftDeletesWithAudit;

    public const KINDS = ['dry_dock', 'floating_dock', 'slipway', 'building_berth', 'quay', 'assembly_area', 'crane', 'shiplift'];

    /** Kinds that hold a whole vessel: it must fit, and confirmed bookings may not overlap. */
    public const VESSEL_KINDS = ['dry_dock', 'floating_dock', 'slipway', 'building_berth', 'quay', 'shiplift'];

    /** Kinds that lift: a booking's load may not exceed the capacity. */
    public const LIFTING_KINDS = ['crane', 'shiplift', 'floating_dock'];

    /** Shared floor: bookings may overlap while their areas fit. */
    public const AREA_KINDS = ['assembly_area'];

    protected $table = 'sb_facilities';

    protected $fillable = [
        'code', 'name', 'kind', 'max_length_m', 'max_beam_m', 'max_draft_m', 'lift_capacity_t', 'floor_area_m2', 'line_id', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'max_length_m' => 'decimal:2',
            'max_beam_m' => 'decimal:2',
            'max_draft_m' => 'decimal:2',
            'lift_capacity_t' => 'decimal:2',
            'floor_area_m2' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    /** Bookings go with their facility into the trash and back. */
    public function softDeleteCascades(): array
    {
        return [[FacilityReservation::class, 'facility_id']];
    }

    public function line(): BelongsTo
    {
        return $this->belongsTo(Line::class);
    }

    public function reservations(): HasMany
    {
        return $this->hasMany(FacilityReservation::class);
    }

    public function holdsVessels(): bool
    {
        return in_array($this->kind, self::VESSEL_KINDS, true);
    }

    public function lifts(): bool
    {
        return in_array($this->kind, self::LIFTING_KINDS, true);
    }

    public function isSharedArea(): bool
    {
        return in_array($this->kind, self::AREA_KINDS, true);
    }
}
