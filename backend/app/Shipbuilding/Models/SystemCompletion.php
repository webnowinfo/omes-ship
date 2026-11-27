<?php

namespace App\Shipbuilding\Models;

use App\Models\Concerns\HasTenant;
use App\Models\Concerns\SoftDeletesWithAudit;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One completion stage of a system — mechanical completion, commissioned,
 * handed over — signed by the yard and countersigned by the owner. It counts
 * once both have signed, and covers the system's subsystems. Deleting it
 * withdraws the signatures.
 */
class SystemCompletion extends Model
{
    use HasTenant;
    use SoftDeletesWithAudit;

    public const STAGES = ['mechanical_completion', 'commissioned', 'handed_over'];

    protected $table = 'sb_system_completions';

    protected $fillable = ['system_id', 'stage', 'notes'];

    protected function casts(): array
    {
        return [
            'signed_at' => 'datetime',
            'owner_signed_at' => 'datetime',
            'owner_on_behalf' => 'boolean',
        ];
    }

    public function system(): BelongsTo
    {
        return $this->belongsTo(ShipSystem::class, 'system_id')->withTrashed();
    }

    public function yardSigner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'signed_yard_by_id');
    }

    public function ownerSigner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'signed_owner_by_id');
    }

    public function isComplete(): bool
    {
        return $this->signed_at !== null && $this->owner_signed_at !== null;
    }
}
