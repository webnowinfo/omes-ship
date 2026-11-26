<?php

namespace App\Shipbuilding\Models;

use App\Models\Concerns\HasTenant;
use App\Models\Concerns\SoftDeletesWithAudit;
use App\Models\Material;
use App\Models\MaterialLot;
use App\Models\User;
use App\Models\Workstation;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A cutting plan: the parts nested on one plate of one stock material,
 * usually imported from the nesting software with its CNC program name.
 *
 * planned → released (to the shop floor) → cut; or cancelled. Only a planned
 * nest is edited; a cut nest is the record of which plate — which heat — its
 * parts came from, so it is never deleted.
 */
class Nest extends Model
{
    use HasFactory;
    use HasTenant;
    use SoftDeletesWithAudit;

    public const STATUSES = ['planned', 'released', 'cut', 'cancelled'];

    protected $table = 'sb_nests';

    protected $attributes = ['status' => 'planned'];

    protected $fillable = [
        'project_id', 'nest_no', 'material_id', 'workstation_id', 'plate_length_mm', 'plate_width_mm', 'utilisation_pct', 'program_ref',
    ];

    protected function casts(): array
    {
        return [
            'plate_length_mm' => 'decimal:1',
            'plate_width_mm' => 'decimal:1',
            'utilisation_pct' => 'decimal:2',
            'released_at' => 'datetime',
            'cut_at' => 'datetime',
        ];
    }

    public function softDeleteCascades(): array
    {
        return [[NestPart::class, 'nest_id']];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }

    public function materialLot(): BelongsTo
    {
        return $this->belongsTo(MaterialLot::class);
    }

    public function sourceRemnant(): BelongsTo
    {
        return $this->belongsTo(Remnant::class, 'source_remnant_id')->withTrashed();
    }

    public function workstation(): BelongsTo
    {
        return $this->belongsTo(Workstation::class);
    }

    public function cutBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cut_by_id');
    }

    public function nestParts(): HasMany
    {
        return $this->hasMany(NestPart::class);
    }

    public function remnants(): HasMany
    {
        return $this->hasMany(Remnant::class);
    }

    /** Planned and released nests still hold their parts; cut ones consumed them. */
    public function isOpen(): bool
    {
        return in_array($this->status, ['planned', 'released'], true);
    }

    /** The plate's area in m². */
    public function plateAreaM2(): float
    {
        return round((float) $this->plate_length_mm * (float) $this->plate_width_mm / 1_000_000, 3);
    }
}
