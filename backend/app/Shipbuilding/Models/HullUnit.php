<?php

namespace App\Shipbuilding\Models;

use App\Models\Concerns\HasTenant;
use App\Models\Concerns\SoftDeletesWithAudit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A node of a project's hull breakdown: the hull itself, a ring section, a
 * block, a panel. `path` lists the ids from the root down, `/1/5/22/`, so a
 * subtree is one `LIKE '/1/5/%'` — HullUnitService keeps it right on create
 * and move.
 */
class HullUnit extends Model
{
    use HasFactory;
    use HasTenant;
    use SoftDeletesWithAudit;

    public const STATUSES = ['planned', 'in_fabrication', 'assembled', 'outfitted', 'painted', 'erected'];

    public const SIDES = ['P', 'S', 'C'];

    protected $table = 'sb_hull_units';

    protected $fillable = [
        'project_id', 'parent_id', 'level_id', 'code', 'name', 'path', 'frame_from', 'frame_to', 'deck', 'side',
        'net_weight_t', 'gross_weight_t', 'cog_x_m', 'cog_y_m', 'cog_z_m', 'status', 'erected_at',
        'erection_seq', 'erection_facility_id', 'erection_crane_id',
    ];

    protected function casts(): array
    {
        return [
            'net_weight_t' => 'decimal:3',
            'gross_weight_t' => 'decimal:3',
            'cog_x_m' => 'decimal:3',
            'cog_y_m' => 'decimal:3',
            'cog_z_m' => 'decimal:3',
            'erected_at' => 'datetime',
            'erection_seq' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        // erected_at goes with the status: set when a unit is erected, cleared when it is not.
        static::saving(function (HullUnit $unit) {
            if ($unit->status === 'erected' && $unit->erected_at === null) {
                $unit->erected_at = now();
            } elseif ($unit->status !== 'erected' && $unit->isDirty('status')) {
                $unit->erected_at = null;
            }
        });
    }

    public function erectionFacility(): BelongsTo
    {
        return $this->belongsTo(Facility::class, 'erection_facility_id');
    }

    public function erectionCrane(): BelongsTo
    {
        return $this->belongsTo(Facility::class, 'erection_crane_id');
    }

    /** Children and parts go with a unit into the trash, all the way down. */
    public function softDeleteCascades(): array
    {
        return [[self::class, 'parent_id'], [Part::class, 'hull_unit_id'], [WeldJoint::class, 'hull_unit_id'], [DimensionalCheck::class, 'hull_unit_id']];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function level(): BelongsTo
    {
        return $this->belongsTo(UnitLevel::class, 'level_id')->withTrashed();
    }

    public function parts(): HasMany
    {
        return $this->hasMany(Part::class);
    }

    /** This unit and everything below it. */
    public function scopeInSubtreeOf(Builder $query, self $unit): Builder
    {
        return $query->where($this->qualifyColumn('path'), 'like', $unit->path.'%');
    }
}
