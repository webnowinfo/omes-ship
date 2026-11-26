<?php

namespace App\Shipbuilding\Models;

use App\Models\Attachment;
use App\Models\Concerns\HasTenant;
use App\Models\MaterialLot;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The mill side of a steel lot (one plate or one bundle): heat number,
 * EN 10204 certificate, class stamp, plate number and measured dimensions.
 */
class SteelLotDetail extends Model
{
    use HasFactory;
    use HasTenant;

    /** `attachments.entity_type` of a mill certificate scan. */
    public const ATTACHMENT_ENTITY = 'sb_steel_lot_certificate';

    protected $table = 'sb_steel_lot_details';

    protected $fillable = [
        'material_lot_id', 'heat_no', 'certificate_type', 'certificate_no', 'class_stamp', 'plate_no',
        'actual_thickness_mm', 'actual_width_mm', 'actual_length_mm',
    ];

    protected function casts(): array
    {
        return [
            'actual_thickness_mm' => 'decimal:2',
            'actual_width_mm' => 'decimal:1',
            'actual_length_mm' => 'decimal:1',
        ];
    }

    public function materialLot(): BelongsTo
    {
        return $this->belongsTo(MaterialLot::class);
    }

    public function certificate(): BelongsTo
    {
        return $this->belongsTo(Attachment::class, 'certificate_attachment_id');
    }
}
