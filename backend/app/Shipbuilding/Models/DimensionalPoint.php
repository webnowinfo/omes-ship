<?php

namespace App\Shipbuilding\Models;

use App\Models\Concerns\HasTenant;
use App\Models\Concerns\SoftDeletesWithAudit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One measured point: deviation and whether it is within tolerance follow the values. */
class DimensionalPoint extends Model
{
    use HasTenant;
    use SoftDeletesWithAudit;

    protected $table = 'sb_dimensional_points';

    protected $fillable = ['dimensional_check_id', 'name', 'nominal_mm', 'measured_mm', 'tolerance_minus_mm', 'tolerance_plus_mm'];

    protected function casts(): array
    {
        return [
            'nominal_mm' => 'decimal:2',
            'measured_mm' => 'decimal:2',
            'tolerance_minus_mm' => 'decimal:2',
            'tolerance_plus_mm' => 'decimal:2',
            'deviation_mm' => 'decimal:2',
            'is_within' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        // Tolerances are magnitudes: −minus … +plus around the nominal.
        static::saving(function (DimensionalPoint $p) {
            $p->deviation_mm = round((float) $p->measured_mm - (float) $p->nominal_mm, 2);
            $p->is_within = (float) $p->deviation_mm >= -abs((float) $p->tolerance_minus_mm) - 0.0001
                && (float) $p->deviation_mm <= abs((float) $p->tolerance_plus_mm) + 0.0001;
        });
    }

    public function check(): BelongsTo
    {
        return $this->belongsTo(DimensionalCheck::class, 'dimensional_check_id')->withTrashed();
    }
}
