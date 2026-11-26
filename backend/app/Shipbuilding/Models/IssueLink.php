<?php

namespace App\Shipbuilding\Models;

use App\Models\Concerns\HasTenant;
use App\Models\Issue;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Ties a non-conformance (core Issue, with its disposition and corrective
 * actions) to the hull unit, weld joint or system it concerns, so the hull
 * unit page lists its NCRs.
 */
class IssueLink extends Model
{
    use HasTenant;

    protected $table = 'sb_issue_links';

    protected $fillable = ['issue_id', 'project_id', 'hull_unit_id', 'weld_joint_id', 'system_id'];

    public function issue(): BelongsTo
    {
        return $this->belongsTo(Issue::class);
    }

    public function hullUnit(): BelongsTo
    {
        return $this->belongsTo(HullUnit::class)->withTrashed();
    }

    public function joint(): BelongsTo
    {
        return $this->belongsTo(WeldJoint::class, 'weld_joint_id')->withTrashed();
    }
}
