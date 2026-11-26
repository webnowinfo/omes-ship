<?php

namespace App\Shipbuilding\Models;

use App\Models\Company;
use App\Models\Concerns\HasTenant;
use App\Models\Concerns\SoftDeletesWithAudit;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A request for one NDT method on a set of joints, to the yard's NDT team or
 * an NDT contractor. requested → in_progress (first result) → reported (every
 * joint has a result). An extension request carries the rejected sample's
 * request in `extension_of_id`.
 */
class NdtRequest extends Model
{
    use HasFactory;
    use HasTenant;
    use SoftDeletesWithAudit;

    public const STATUSES = ['requested', 'in_progress', 'reported'];

    /** Methods requested as NDT; VT is recorded on the weld map itself. */
    public const METHODS = ['MT', 'PT', 'UT', 'PAUT', 'RT'];

    protected $table = 'sb_ndt_requests';

    protected $attributes = ['status' => 'requested'];

    protected $fillable = ['project_id', 'request_no', 'method', 'ndt_company_id', 'extension_of_id', 'requested_by_id', 'requested_at', 'notes'];

    protected function casts(): array
    {
        return ['requested_at' => 'datetime'];
    }

    public function softDeleteCascades(): array
    {
        return [[NdtRequestJoint::class, 'ndt_request_id']];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'ndt_company_id');
    }

    public function extensionOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'extension_of_id')->withTrashed();
    }

    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by_id');
    }

    public function requestJoints(): HasMany
    {
        return $this->hasMany(NdtRequestJoint::class);
    }

    public function results(): HasMany
    {
        return $this->hasMany(NdtResult::class);
    }
}
