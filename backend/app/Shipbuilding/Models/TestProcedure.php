<?php

namespace App\Shipbuilding\Models;

use App\Models\Concerns\HasTenant;
use App\Models\Concerns\SoftDeletesWithAudit;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A commissioning test procedure (code + revision): what to check, the
 * acceptance criteria, and — through its ITP item — who witnesses it.
 */
class TestProcedure extends Model
{
    use HasFactory;
    use HasTenant;
    use SoftDeletesWithAudit;

    public const STAGES = ['mc_check', 'harbour_test', 'dock_trial', 'sea_trial', 'inclining'];

    protected $table = 'sb_test_procedures';

    protected $attributes = ['is_active' => true, 'revision' => 'A'];

    protected $fillable = ['code', 'revision', 'title', 'stage', 'system_kind', 'itp_item_id', 'is_active', 'notes'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function softDeleteCascades(): array
    {
        return [[TestProcedureItem::class, 'test_procedure_id']];
    }

    public function items(): HasMany
    {
        return $this->hasMany(TestProcedureItem::class)->orderBy('sort_order')->orderBy('id');
    }

    public function itpItem(): BelongsTo
    {
        return $this->belongsTo(ItpItem::class)->withTrashed();
    }

    public function label(): string
    {
        return "{$this->code} rev {$this->revision}";
    }

    /** Does the procedure suit a system — its kind appears in the system's name? */
    public function suits(ShipSystem $system): bool
    {
        return filled($this->system_kind) && str_contains(mb_strtolower($system->name), mb_strtolower($this->system_kind));
    }
}
