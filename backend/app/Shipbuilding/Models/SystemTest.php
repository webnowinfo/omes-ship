<?php

namespace App\Shipbuilding\Models;

use App\Models\Concerns\HasTenant;
use App\Models\Concerns\SoftDeletesWithAudit;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A test procedure run on a system (`sb_tests`; named SystemTest to keep
 * clear of test-framework classes):
 *
 * planned → ready (the readiness rule holds) → in_progress → passed,
 * passed_with_punch (open punch items raised on the test) or failed; a
 * failed test is repeated as a new test (`retest_of_id`).
 */
class SystemTest extends Model
{
    use HasFactory;
    use HasTenant;
    use SoftDeletesWithAudit;

    public const STATUSES = ['planned', 'ready', 'in_progress', 'passed', 'passed_with_punch', 'failed'];

    public const PASSED = ['passed', 'passed_with_punch'];

    public const FINISHED = ['passed', 'passed_with_punch', 'failed'];

    protected $table = 'sb_tests';

    protected $attributes = ['status' => 'planned'];

    protected $fillable = [
        'project_id', 'test_no', 'system_id', 'test_procedure_id', 'procedure_code', 'procedure_revision', 'title', 'stage', 'planned_at', 'retest_of_id',
        'campaign_id',
    ];

    protected function casts(): array
    {
        return [
            'planned_at' => 'datetime',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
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

    public function procedure(): BelongsTo
    {
        return $this->belongsTo(TestProcedure::class, 'test_procedure_id')->withTrashed();
    }

    public function results(): HasMany
    {
        return $this->hasMany(TestResult::class, 'test_id')->orderBy('sort_order')->orderBy('id');
    }

    public function inspection(): BelongsTo
    {
        return $this->belongsTo(InspectionRequest::class, 'inspection_request_id')->withTrashed();
    }

    public function retestOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'retest_of_id')->withTrashed();
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(TrialCampaign::class, 'campaign_id')->withTrashed();
    }

    public function finishedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'finished_by_id');
    }

    public function punchItems(): HasMany
    {
        return $this->hasMany(PunchItem::class, 'test_id');
    }

    public function isFinished(): bool
    {
        return in_array($this->status, self::FINISHED, true);
    }

    public function isPassed(): bool
    {
        return in_array($this->status, self::PASSED, true);
    }
}
