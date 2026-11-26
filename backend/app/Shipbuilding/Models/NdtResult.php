<?php

namespace App\Shipbuilding\Models;

use App\Models\Attachment;
use App\Models\Concerns\HasTenant;
use App\Models\User;
use App\Models\Worker;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One examination of one joint by one method: the inspection record, never edited. */
class NdtResult extends Model
{
    use HasTenant;

    public const RESULTS = ['accepted', 'rejected'];

    /** `attachments.entity_type` of an NDT report. */
    public const ATTACHMENT_ENTITY = 'sb_ndt_report';

    protected $table = 'sb_ndt_results';

    protected $fillable = [
        'ndt_request_id', 'weld_joint_id', 'method', 'inspector_worker_id', 'inspector_qualification_id', 'result', 'defect_code',
        'defect_position_mm', 'defect_length_mm', 'report_no', 'examined_at', 'recorded_by_id',
    ];

    protected function casts(): array
    {
        return [
            'examined_at' => 'datetime',
            'defect_position_mm' => 'decimal:1',
            'defect_length_mm' => 'decimal:1',
        ];
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(NdtRequest::class, 'ndt_request_id')->withTrashed();
    }

    public function joint(): BelongsTo
    {
        return $this->belongsTo(WeldJoint::class, 'weld_joint_id')->withTrashed();
    }

    public function inspector(): BelongsTo
    {
        return $this->belongsTo(Worker::class, 'inspector_worker_id');
    }

    public function qualification(): BelongsTo
    {
        return $this->belongsTo(WorkerQualification::class, 'inspector_qualification_id')->withTrashed();
    }

    public function report(): BelongsTo
    {
        return $this->belongsTo(Attachment::class, 'report_attachment_id');
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by_id');
    }
}
