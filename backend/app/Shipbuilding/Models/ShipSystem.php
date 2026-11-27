<?php

namespace App\Shipbuilding\Models;

use App\Models\Concerns\HasTenant;
use App\Models\Concerns\SoftDeletesWithAudit;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A ship system (functional breakdown, SFI numbering): system → subsystem,
 * with the order in which it is commissioned. Named ShipSystem because
 * "System" shadows PHP's own names too easily.
 */
class ShipSystem extends Model
{
    use HasFactory;
    use HasTenant;
    use SoftDeletesWithAudit;

    protected $table = 'sb_systems';

    protected $fillable = ['project_id', 'parent_id', 'code', 'name', 'discipline', 'commissioning_order'];

    protected function casts(): array
    {
        return ['commissioning_order' => 'integer'];
    }

    public function softDeleteCascades(): array
    {
        return [[self::class, 'parent_id'], [SystemTest::class, 'system_id'], [SystemCompletion::class, 'system_id']];
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id')->withTrashed();
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function equipment(): HasMany
    {
        return $this->hasMany(Equipment::class, 'system_id');
    }

    /** This system and every subsystem below it. @return list<int> */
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
