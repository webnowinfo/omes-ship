<?php

namespace App\Shipbuilding\Models;

use App\Models\Concerns\HasTenant;
use App\Models\Concerns\SoftDeletesWithAudit;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A class surveyor or owner representative given access to one project in the portal. */
class ProjectMember extends Model
{
    use HasTenant;
    use SoftDeletesWithAudit;

    public const PARTIES = ['owner', 'class'];

    /** The role a member of each party holds. */
    public const ROLES = ['owner' => 'Owner representative', 'class' => 'Surveyor'];

    protected $table = 'sb_project_members';

    protected $fillable = ['project_id', 'user_id', 'party'];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
