<?php

namespace App\Shipbuilding\Models;

use App\Models\Company;
use App\Models\Concerns\HasTenant;
use App\Models\Worker;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The shipyard's 1:1 extension of a core worker: trade, subcontractor and
 * badge number. Edited, never deleted on its own — clearing the fields is how
 * a worker leaves a trade, and the row goes with the worker.
 */
class WorkerProfile extends Model
{
    use HasFactory;
    use HasTenant;

    protected $table = 'sb_worker_profiles';

    protected $fillable = ['worker_id', 'trade_id', 'contractor_company_id', 'badge_no'];

    public function worker(): BelongsTo
    {
        return $this->belongsTo(Worker::class);
    }

    public function trade(): BelongsTo
    {
        return $this->belongsTo(Trade::class);
    }

    public function contractor(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'contractor_company_id');
    }
}
