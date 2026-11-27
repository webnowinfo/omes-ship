<?php

namespace App\Shipbuilding\Models;

use App\Models\Company;
use App\Models\Concerns\HasTenant;
use App\Models\Concerns\SoftDeletesWithAudit;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A punch item from a walk-down: open → cleared (by the yard) → verified (by
 * the party that raised it) → closed. A rejected clearance goes back to open.
 *
 *   A  before the system's test or mechanical completion
 *   B  before delivery
 *   C  may stay open at delivery with the owner's agreement
 */
class PunchItem extends Model
{
    use HasFactory;
    use HasTenant;
    use SoftDeletesWithAudit;

    public const CATEGORIES = ['A', 'B', 'C'];

    public const PARTIES = ['yard_qc', 'owner', 'class'];

    public const STATUSES = ['open', 'cleared', 'verified', 'closed'];

    /** Not yet closed. */
    public const OPEN = ['open', 'cleared', 'verified'];

    /** `attachments.entity_type` of its photos. */
    public const ATTACHMENT_ENTITY = 'sb_punch_photo';

    protected $table = 'sb_punch_items';

    protected $attributes = ['status' => 'open'];

    protected $fillable = [
        'project_id', 'punch_no', 'system_id', 'zone_id', 'test_id', 'category', 'description', 'location', 'raised_by_party', 'raised_by_id',
        'responsible_trade_id', 'contractor_company_id', 'due_date',
    ];

    protected function casts(): array
    {
        return [
            'due_date' => 'date',
            'cleared_at' => 'datetime',
            'verified_at' => 'datetime',
            'closed_at' => 'datetime',
            'owner_agreed_at' => 'datetime',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function system(): BelongsTo
    {
        return $this->belongsTo(ShipSystem::class, 'system_id')->withTrashed();
    }

    public function zone(): BelongsTo
    {
        return $this->belongsTo(Zone::class)->withTrashed();
    }

    public function test(): BelongsTo
    {
        return $this->belongsTo(SystemTest::class, 'test_id')->withTrashed();
    }

    public function trade(): BelongsTo
    {
        return $this->belongsTo(Trade::class, 'responsible_trade_id')->withTrashed();
    }

    public function contractor(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'contractor_company_id');
    }

    public function raisedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'raised_by_id');
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN, true);
    }

    public function overdue(): bool
    {
        return $this->isOpen() && $this->due_date !== null && $this->due_date->lt(today());
    }
}
