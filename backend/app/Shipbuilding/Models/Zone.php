<?php

namespace App\Shipbuilding\Models;

use App\Models\Concerns\HasTenant;
use App\Models\Concerns\SoftDeletesWithAudit;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The spatial breakdown for outfitting, separate from the hull (product)
 * tree: zone → compartment → room, tank or void — and the hull units it spans.
 */
class Zone extends Model
{
    use HasFactory;
    use HasTenant;
    use SoftDeletesWithAudit;

    public const KINDS = ['zone', 'compartment', 'room', 'tank', 'void'];

    protected $table = 'sb_zones';

    protected $attributes = ['kind' => 'zone'];

    protected $fillable = ['project_id', 'parent_id', 'code', 'name', 'kind', 'deck', 'frame_from', 'frame_to'];

    public function softDeleteCascades(): array
    {
        return [[self::class, 'parent_id']];
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id')->withTrashed();
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function hullUnits(): BelongsToMany
    {
        return $this->belongsToMany(HullUnit::class, 'sb_zone_hull_units');
    }

    /** This zone and every compartment, room or tank below it. @return list<int> */
    public function subtreeIds(): array
    {
        $ids = [$this->id];
        $frontier = [$this->id];
        while ($frontier !== []) {
            $frontier = self::whereIn('parent_id', $frontier)->pluck('id')->all();
            $ids = [...$ids, ...$frontier];
        }

        return $ids;
    }
}
