<?php

namespace App\Shipbuilding\Models;

use App\Models\Concerns\HasTenant;
use App\Models\Concerns\SoftDeletesWithAudit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A joint on an NDT request, with the length to examine (null: the full length). */
class NdtRequestJoint extends Model
{
    use HasTenant;
    use SoftDeletesWithAudit;

    protected $table = 'sb_ndt_request_joints';

    protected $fillable = ['ndt_request_id', 'weld_joint_id', 'extent_mm'];

    protected function casts(): array
    {
        return ['extent_mm' => 'decimal:1'];
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(NdtRequest::class, 'ndt_request_id')->withTrashed();
    }

    public function joint(): BelongsTo
    {
        return $this->belongsTo(WeldJoint::class, 'weld_joint_id')->withTrashed();
    }

    /** Examined by sampling: less than the joint's full length. */
    public function isSample(): bool
    {
        $length = (float) $this->joint?->length_mm;

        return $this->extent_mm !== null && $length > 0 && (float) $this->extent_mm < $length;
    }
}
