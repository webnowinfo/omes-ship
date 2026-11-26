<?php

namespace App\Shipbuilding\Models;

use App\Models\Attachment;
use App\Models\Concerns\HasTenant;
use App\Models\Concerns\SoftDeletesWithAudit;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One revision of a production drawing in a project's register.
 *
 * draft → released (the revision the shop builds to) → superseded (when a
 * later revision of the same drawing number is released). Releasing a
 * revision flags the parts still on an older one (DrawingChangeService).
 */
class Drawing extends Model
{
    use HasFactory;
    use HasTenant;
    use SoftDeletesWithAudit;

    public const STATUSES = ['draft', 'released', 'superseded'];

    /** `attachments.entity_type` of a drawing file. */
    public const ATTACHMENT_ENTITY = 'sb_drawing';

    protected $table = 'sb_drawings';

    protected $attributes = ['status' => 'draft'];

    protected $fillable = ['project_id', 'hull_unit_id', 'drawing_no', 'revision', 'title'];

    protected function casts(): array
    {
        return ['released_at' => 'datetime'];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function hullUnit(): BelongsTo
    {
        return $this->belongsTo(HullUnit::class)->withTrashed();
    }

    public function releasedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'released_by_id');
    }

    public function file(): BelongsTo
    {
        return $this->belongsTo(Attachment::class, 'attachment_id');
    }
}
