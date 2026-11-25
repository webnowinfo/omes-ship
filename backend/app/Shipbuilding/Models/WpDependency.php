<?php

namespace App\Shipbuilding\Models;

use App\Models\Concerns\HasTenant;
use App\Models\Concerns\SoftDeletesWithAudit;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * "B" cannot start (or finish) until "A" has started (or finished), plus a lag
 * in days — negative for a lead. Finish-to-start is the common case.
 */
class WpDependency extends Model
{
    use HasFactory;
    use HasTenant;
    use SoftDeletesWithAudit;

    public const TYPES = ['FS', 'SS', 'FF', 'SF'];

    protected $table = 'sb_wp_dependencies';

    protected $fillable = ['predecessor_id', 'successor_id', 'type', 'lag_days'];

    protected function casts(): array
    {
        return ['lag_days' => 'decimal:1'];
    }

    public function predecessor(): BelongsTo
    {
        return $this->belongsTo(WorkPackage::class, 'predecessor_id');
    }

    public function successor(): BelongsTo
    {
        return $this->belongsTo(WorkPackage::class, 'successor_id');
    }
}
