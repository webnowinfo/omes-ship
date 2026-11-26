<?php

namespace App\Shipbuilding\Models;

use App\Models\Concerns\HasTenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * What a welding qualification covers (ISO 9606-1 or equal): process, joint
 * type, material group, thickness range, positions — and when its continuity
 * was last confirmed. 1:1 with a WorkerQualification of category `welding`.
 */
class WelderScope extends Model
{
    use HasFactory;
    use HasTenant;

    protected $table = 'sb_welder_scopes';

    protected $fillable = [
        'worker_qualification_id', 'standard', 'process', 'joint_type', 'material_group', 'thickness_min_mm', 'thickness_max_mm',
        'outside_diameter_min_mm', 'positions', 'last_continuity_at',
    ];

    protected function casts(): array
    {
        return [
            'positions' => 'array',
            'thickness_min_mm' => 'decimal:2',
            'thickness_max_mm' => 'decimal:2',
            'outside_diameter_min_mm' => 'decimal:1',
            'last_continuity_at' => 'date',
        ];
    }

    public function qualification(): BelongsTo
    {
        return $this->belongsTo(WorkerQualification::class, 'worker_qualification_id')->withTrashed();
    }

    public function confirmedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'continuity_confirmed_by_id');
    }

    public function confirmations(): HasMany
    {
        return $this->hasMany(WelderContinuity::class)->latest('confirmed_on');
    }
}
