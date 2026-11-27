<?php

namespace App\Shipbuilding\Models;

use App\Models\Concerns\HasTenant;
use App\Models\Concerns\SoftDeletesWithAudit;
use App\Models\Material;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A cable of the cable schedule, from one piece of equipment (or location)
 * to another along a route of zones: pulled, terminated at each end,
 * insulation tested, connected.
 */
class Cable extends Model
{
    use HasFactory;
    use HasTenant;
    use SoftDeletesWithAudit;

    public const STATUSES = ['planned', 'pulled', 'terminated_from', 'terminated_to', 'insulation_tested', 'connected'];

    /** Minimum insulation resistance accepted at the test (MΩ). */
    public const MIN_INSULATION_MOHM = 1.0;

    protected $table = 'sb_cables';

    protected $attributes = ['status' => 'planned'];

    protected $fillable = [
        'project_id', 'cable_no', 'cable_type', 'material_id', 'system_id', 'from_equipment_id', 'to_equipment_id', 'from_location', 'to_location',
        'design_length_m', 'route',
    ];

    protected function casts(): array
    {
        return [
            'route' => 'array',
            'design_length_m' => 'decimal:1',
            'pulled_length_m' => 'decimal:1',
            'insulation_resistance_mohm' => 'decimal:2',
            'pulled_at' => 'datetime',
            'from_terminated_at' => 'datetime',
            'to_terminated_at' => 'datetime',
            'tested_at' => 'datetime',
            'connected_at' => 'datetime',
        ];
    }

    public function system(): BelongsTo
    {
        return $this->belongsTo(ShipSystem::class, 'system_id')->withTrashed();
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }

    public function fromEquipment(): BelongsTo
    {
        return $this->belongsTo(Equipment::class, 'from_equipment_id')->withTrashed();
    }

    public function toEquipment(): BelongsTo
    {
        return $this->belongsTo(Equipment::class, 'to_equipment_id')->withTrashed();
    }

    public function atLeast(string $status): bool
    {
        return array_search($this->status, self::STATUSES, true) >= array_search($status, self::STATUSES, true);
    }

    /** Ends terminated: 0, 1 or 2. */
    public function endsTerminated(): int
    {
        return ($this->from_terminated_at ? 1 : 0) + ($this->to_terminated_at ? 1 : 0);
    }

    public function fromLabel(): ?string
    {
        return $this->fromEquipment?->tag_no ?? $this->from_location;
    }

    public function toLabel(): ?string
    {
        return $this->toEquipment?->tag_no ?? $this->to_location;
    }
}
