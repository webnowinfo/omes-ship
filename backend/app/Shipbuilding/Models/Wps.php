<?php

namespace App\Shipbuilding\Models;

use App\Models\Concerns\HasTenant;
use App\Models\Concerns\SoftDeletesWithAudit;
use App\Models\Material;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One revision of a welding procedure specification.
 *
 * draft → approved → withdrawn. Approving a revision withdraws the code's
 * earlier approved one, so a code has one current revision; only an approved
 * revision can be assigned to a joint or welded to.
 */
class Wps extends Model
{
    use HasFactory;
    use HasTenant;
    use SoftDeletesWithAudit;

    public const STATUSES = ['draft', 'approved', 'withdrawn'];

    /** ISO 4063 process numbers in use in hull and pipe work. */
    public const PROCESSES = ['111', '114', '121', '135', '136', '138', '141'];

    public const JOINT_TYPES = ['BW', 'FW'];

    /** ISO 6947 welding positions. */
    public const POSITIONS = ['PA', 'PB', 'PC', 'PD', 'PE', 'PF', 'PG', 'H-L045', 'J-L045'];

    protected $table = 'sb_wps';

    protected $attributes = ['status' => 'draft'];

    protected $fillable = [
        'code', 'revision', 'pqr_id', 'standard', 'process', 'joint_type', 'material_group', 'thickness_min_mm', 'thickness_max_mm',
        'positions', 'consumable_classification', 'consumable_material_id', 'preheat_min_c', 'interpass_max_c',
        'heat_input_min', 'heat_input_max', 'shielding_gas', 'class_approval',
    ];

    protected function casts(): array
    {
        return [
            'positions' => 'array',
            'thickness_min_mm' => 'decimal:2',
            'thickness_max_mm' => 'decimal:2',
            'heat_input_min' => 'decimal:2',
            'heat_input_max' => 'decimal:2',
            'preheat_min_c' => 'integer',
            'interpass_max_c' => 'integer',
            'approved_at' => 'datetime',
        ];
    }

    public function pqr(): BelongsTo
    {
        return $this->belongsTo(Pqr::class)->withTrashed();
    }

    public function consumable(): BelongsTo
    {
        return $this->belongsTo(Material::class, 'consumable_material_id');
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by_id');
    }

    public function label(): string
    {
        return "{$this->code} rev {$this->revision}";
    }
}
