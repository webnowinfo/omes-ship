<?php

namespace App\Shipbuilding\Models;

use App\Models\Concerns\HasTenant;
use App\Models\Concerns\SoftDeletesWithAudit;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A level of the hull breakdown — hull, grand block, ring section, block,
 * panel, module — in the yard's own words. `depth` orders them for display
 * only; the tree does not enforce it, so levels can be skipped.
 */
class UnitLevel extends Model
{
    use HasFactory;
    use HasTenant;
    use SoftDeletesWithAudit;

    protected $table = 'sb_unit_levels';

    protected $fillable = ['code', 'name', 'depth', 'is_erection_unit'];

    protected function casts(): array
    {
        return ['depth' => 'integer', 'is_erection_unit' => 'boolean'];
    }

    public function units(): HasMany
    {
        return $this->hasMany(HullUnit::class, 'level_id');
    }
}
