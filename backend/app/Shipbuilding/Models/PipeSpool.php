<?php

namespace App\Shipbuilding\Models;

use App\Models\Concerns\HasTenant;
use App\Models\Concerns\SoftDeletesWithAudit;
use App\Models\Material;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A prefabricated pipe spool from its isometric: fabricated, welded, NDT
 * accepted (every weld joint), pressure tested, coated, delivered, installed
 * (by scan, in its planned zone) and finally system tested.
 */
class PipeSpool extends Model
{
    use HasFactory;
    use HasTenant;
    use SoftDeletesWithAudit;

    public const STATUSES = ['planned', 'fabricated', 'welded', 'ndt_accepted', 'pressure_tested', 'coated', 'delivered', 'installed', 'system_tested'];

    protected $table = 'sb_pipe_spools';

    protected $attributes = ['status' => 'planned'];

    protected $fillable = [
        'project_id', 'spool_no', 'system_id', 'zone_id', 'hull_unit_id', 'iso_drawing_no', 'iso_revision', 'line_class', 'material_id',
        'nominal_diameter', 'length_m', 'weight_kg', 'test_pressure_bar', 'coating_spec', 'location',
    ];

    protected function casts(): array
    {
        return [
            'length_m' => 'decimal:2',
            'weight_kg' => 'decimal:1',
            'test_pressure_bar' => 'decimal:2',
            'pressure_tested_at' => 'datetime',
            'installed_at' => 'datetime',
        ];
    }

    public function softDeleteCascades(): array
    {
        return [[WeldJoint::class, 'spool_id']];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function system(): BelongsTo
    {
        return $this->belongsTo(ShipSystem::class, 'system_id')->withTrashed();
    }

    public function zone(): BelongsTo
    {
        return $this->belongsTo(Zone::class)->withTrashed();
    }

    public function hullUnit(): BelongsTo
    {
        return $this->belongsTo(HullUnit::class)->withTrashed();
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }

    public function joints(): HasMany
    {
        return $this->hasMany(WeldJoint::class, 'spool_id');
    }

    public function atLeast(string $status): bool
    {
        return array_search($this->status, self::STATUSES, true) >= array_search($status, self::STATUSES, true);
    }
}
