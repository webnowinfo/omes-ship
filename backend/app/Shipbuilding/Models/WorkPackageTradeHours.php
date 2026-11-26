<?php

namespace App\Shipbuilding\Models;

use App\Models\Concerns\HasTenant;
use App\Models\Concerns\SoftDeletesWithAudit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** How many of a package's budgeted hours fall to one trade — feeds trade loading. */
class WorkPackageTradeHours extends Model
{
    use HasTenant;
    use SoftDeletesWithAudit;

    protected $table = 'sb_work_package_trade_hours';

    protected $fillable = ['work_package_id', 'trade_id', 'budget_hours'];

    protected function casts(): array
    {
        return ['budget_hours' => 'decimal:1'];
    }

    public function workPackage(): BelongsTo
    {
        return $this->belongsTo(WorkPackage::class);
    }

    public function trade(): BelongsTo
    {
        return $this->belongsTo(Trade::class)->withTrashed();
    }
}
