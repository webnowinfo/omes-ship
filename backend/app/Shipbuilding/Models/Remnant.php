<?php

namespace App\Shipbuilding\Models;

use App\Models\Concerns\HasTenant;
use App\Models\Concerns\SoftDeletesWithAudit;
use App\Models\MaterialLot;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A usable offcut. It keeps its plate's lot — and so the heat number and
 * certificate — and can be nested again, in this project or the next.
 */
class Remnant extends Model
{
    use HasFactory;
    use HasTenant;
    use SoftDeletesWithAudit;

    public const STATUSES = ['available', 'used', 'scrapped'];

    protected $table = 'sb_remnants';

    protected $attributes = ['status' => 'available'];

    protected $fillable = ['remnant_no', 'nest_id', 'material_lot_id', 'length_mm', 'width_mm', 'area_m2', 'warehouse_id', 'status'];

    protected function casts(): array
    {
        return [
            'length_mm' => 'decimal:1',
            'width_mm' => 'decimal:1',
            'area_m2' => 'decimal:3',
        ];
    }

    protected static function booted(): void
    {
        // The area always follows the measured size.
        static::saving(function (Remnant $remnant) {
            $remnant->area_m2 = round((float) $remnant->length_mm * (float) $remnant->width_mm / 1_000_000, 3);
        });
    }

    public function nest(): BelongsTo
    {
        return $this->belongsTo(Nest::class)->withTrashed();
    }

    public function usedInNest(): BelongsTo
    {
        return $this->belongsTo(Nest::class, 'used_in_nest_id')->withTrashed();
    }

    public function materialLot(): BelongsTo
    {
        return $this->belongsTo(MaterialLot::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /** Whether a nest of `$length` × `$width` mm fits on this offcut, either way round. */
    public function fits(float $length, float $width): bool
    {
        $l = (float) $this->length_mm;
        $w = (float) $this->width_mm;

        return ($l >= $length && $w >= $width) || ($l >= $width && $w >= $length);
    }
}
