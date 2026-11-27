<?php

namespace App\Shipbuilding\Models;

use App\Models\Concerns\HasTenant;
use App\Models\Concerns\SoftDeletesWithAudit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A dock trial or the sea trials: dates planned and actual, and the trial
 * items run in it (speed, endurance, crash stop, turning circle, anchoring,
 * steering gear, noise and vibration) as system tests.
 */
class TrialCampaign extends Model
{
    use HasTenant;
    use SoftDeletesWithAudit;

    public const KINDS = ['dock', 'sea'];

    protected $table = 'sb_trial_campaigns';

    protected $fillable = ['project_id', 'kind', 'name', 'planned_start', 'planned_end', 'actual_start', 'actual_end', 'notes'];

    protected function casts(): array
    {
        return [
            'planned_start' => 'date',
            'planned_end' => 'date',
            'actual_start' => 'datetime',
            'actual_end' => 'datetime',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function tests(): HasMany
    {
        return $this->hasMany(SystemTest::class, 'campaign_id');
    }

    public function status(): string
    {
        return match (true) {
            $this->actual_end !== null => 'completed',
            $this->actual_start !== null => 'under_way',
            default => 'planned',
        };
    }
}
