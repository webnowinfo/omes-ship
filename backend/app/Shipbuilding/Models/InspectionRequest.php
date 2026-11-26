<?php

namespace App\Shipbuilding\Models;

use App\Models\Concerns\HasTenant;
use App\Models\Concerns\SoftDeletesWithAudit;
use App\Models\Issue;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A call to the parties of an ITP item to inspect (a unit, a joint, a
 * system), at a time no earlier than the item's notice allows.
 * requested → confirmed / postponed → inspected (every called party signed);
 * or cancelled.
 */
class InspectionRequest extends Model
{
    use HasFactory;
    use HasTenant;
    use SoftDeletesWithAudit;

    public const STATUSES = ['requested', 'confirmed', 'postponed', 'inspected', 'cancelled'];

    public const RESULTS = ['accepted', 'accepted_with_comments', 'rejected', 'waived'];

    /** Results that release a hold point. */
    public const RELEASING = ['accepted', 'accepted_with_comments', 'waived'];

    protected $table = 'sb_inspection_requests';

    protected $attributes = ['status' => 'requested'];

    protected $fillable = [
        'project_id', 'request_no', 'itp_item_id', 'work_package_id', 'hull_unit_id', 'system_id', 'weld_joint_id', 'location',
        'requested_for', 'requested_by_id', 'notes',
    ];

    protected function casts(): array
    {
        return ['requested_for' => 'datetime'];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(ItpItem::class, 'itp_item_id')->withTrashed();
    }

    public function workPackage(): BelongsTo
    {
        return $this->belongsTo(WorkPackage::class)->withTrashed();
    }

    public function hullUnit(): BelongsTo
    {
        return $this->belongsTo(HullUnit::class)->withTrashed();
    }

    public function joint(): BelongsTo
    {
        return $this->belongsTo(WeldJoint::class, 'weld_joint_id')->withTrashed();
    }

    public function holdIssue(): BelongsTo
    {
        return $this->belongsTo(Issue::class, 'hold_issue_id');
    }

    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by_id');
    }

    public function parties(): HasMany
    {
        return $this->hasMany(InspectionRequestParty::class);
    }
}
