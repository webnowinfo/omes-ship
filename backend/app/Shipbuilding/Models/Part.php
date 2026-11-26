<?php

namespace App\Shipbuilding\Models;

use App\Models\Concerns\HasTenant;
use App\Models\Concerns\SoftDeletesWithAudit;
use App\Models\Material;
use App\Models\MaterialLot;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A fabricated part — plate, profile, bracket, pipe — of the lowest hull unit
 * it is assembled into. A large table (tens of thousands per hull): always
 * served page by page, never live-synced.
 */
class Part extends Model
{
    use HasFactory;
    use HasTenant;
    use SoftDeletesWithAudit;

    public const TYPES = ['plate', 'profile', 'bracket', 'pipe', 'other'];

    public const STATUSES = ['planned', 'nested', 'cut', 'formed', 'fitted'];

    protected $table = 'sb_parts';

    protected $fillable = [
        'project_id', 'hull_unit_id', 'part_no', 'drawing_no', 'drawing_revision', 'part_type', 'material_id',
        'thickness_mm', 'length_mm', 'width_mm', 'net_weight_kg', 'quantity', 'needs_forming', 'status',
    ];

    protected function casts(): array
    {
        return [
            'thickness_mm' => 'decimal:2',
            'length_mm' => 'decimal:1',
            'width_mm' => 'decimal:1',
            'net_weight_kg' => 'decimal:2',
            'quantity' => 'integer',
            'needs_forming' => 'boolean',
            'cut_at' => 'datetime',
            'revision_flag_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // A part brought up to the revision that flagged it (re-imported, or
        // edited by hand) is no longer out of date.
        static::saving(function (Part $part) {
            if ($part->revision_flag_at !== null && $part->isDirty('drawing_revision') && $part->drawing_revision === $part->revision_flag_rev) {
                $part->revision_flag_at = null;
                $part->revision_flag_rev = null;
            }
        });
    }

    /** A deleted part leaves the nests it was placed in. */
    public function softDeleteCascades(): array
    {
        return [[NestPart::class, 'part_id']];
    }

    public function nestParts(): HasMany
    {
        return $this->hasMany(NestPart::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function hullUnit(): BelongsTo
    {
        return $this->belongsTo(HullUnit::class)->withTrashed();
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }

    public function materialLot(): BelongsTo
    {
        return $this->belongsTo(MaterialLot::class);
    }
}
