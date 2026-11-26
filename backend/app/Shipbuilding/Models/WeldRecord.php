<?php

namespace App\Shipbuilding\Models;

use App\Models\Concerns\HasTenant;
use App\Models\Concerns\SoftDeletesWithAudit;
use App\Models\MaterialLot;
use App\Models\User;
use App\Models\Worker;
use App\Models\WorkOrder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Who welded (a segment of) a joint, to which WPS, with which consumable lot, under which qualification. */
class WeldRecord extends Model
{
    use HasFactory;
    use HasTenant;
    use SoftDeletesWithAudit;

    protected $table = 'sb_weld_records';

    protected $fillable = [
        'weld_joint_id', 'worker_id', 'worker_qualification_id', 'wps_id', 'consumable_lot_id', 'work_order_id', 'welded_at',
        'length_mm', 'preheat_measured_c', 'is_repair', 'recorded_by_id',
    ];

    protected function casts(): array
    {
        return [
            'welded_at' => 'datetime',
            'length_mm' => 'decimal:1',
            'preheat_measured_c' => 'integer',
            'is_repair' => 'boolean',
        ];
    }

    public function joint(): BelongsTo
    {
        return $this->belongsTo(WeldJoint::class, 'weld_joint_id')->withTrashed();
    }

    public function worker(): BelongsTo
    {
        return $this->belongsTo(Worker::class);
    }

    public function qualification(): BelongsTo
    {
        return $this->belongsTo(WorkerQualification::class, 'worker_qualification_id')->withTrashed();
    }

    public function wps(): BelongsTo
    {
        return $this->belongsTo(Wps::class)->withTrashed();
    }

    public function consumableLot(): BelongsTo
    {
        return $this->belongsTo(MaterialLot::class, 'consumable_lot_id');
    }

    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class);
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by_id');
    }
}
