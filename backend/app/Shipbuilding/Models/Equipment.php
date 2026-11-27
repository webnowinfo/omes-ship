<?php

namespace App\Shipbuilding\Models;

use App\Models\Company;
use App\Models\Concerns\HasTenant;
use App\Models\Concerns\SoftDeletesWithAudit;
use App\Models\Material;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A tagged piece of equipment (P-721-01): where it belongs (system), where it
 * goes (zone, hull unit), who supplies it, and its life from ordered to
 * commissioned. While it waits — received, in store, issued, even installed
 * but not yet commissioned — it is preserved every `preservation_interval_days`.
 */
class Equipment extends Model
{
    use HasFactory;
    use HasTenant;
    use SoftDeletesWithAudit;

    public const STATUSES = ['ordered', 'received', 'in_store', 'issued', 'installed', 'aligned', 'connected', 'commissioned'];

    /** `attachments.entity_type` of vendor documents and certificates. */
    public const ATTACHMENT_ENTITY = 'sb_equipment_document';

    protected $table = 'sb_equipment';

    protected $attributes = ['status' => 'ordered'];

    protected $fillable = [
        'project_id', 'tag_no', 'name', 'system_id', 'zone_id', 'hull_unit_id', 'material_id', 'supplier_company_id', 'purchase_ref', 'serial_no',
        'owner_supplied', 'weight_kg', 'status', 'preservation_interval_days', 'last_preserved_at', 'preservation_task',
    ];

    protected function casts(): array
    {
        return [
            'owner_supplied' => 'boolean',
            'weight_kg' => 'decimal:1',
            'preservation_interval_days' => 'integer',
            'last_preserved_at' => 'date',
            'installed_at' => 'datetime',
            'install_checklist' => 'array',
        ];
    }

    protected static function booted(): void
    {
        // installed_at follows the status the first time it reaches "installed" or beyond.
        static::saving(function (Equipment $e) {
            if ($e->isDirty('status') && $e->installed_at === null && $e->isInstalled()) {
                $e->installed_at = now();
            } elseif ($e->isDirty('status') && ! $e->isInstalled()) {
                $e->installed_at = null;
            }
        });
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

    public function hullUnit(): BelongsTo
    {
        return $this->belongsTo(HullUnit::class)->withTrashed();
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'supplier_company_id');
    }

    public function preservations(): HasMany
    {
        return $this->hasMany(EquipmentPreservation::class)->latest('preserved_on');
    }

    /** Installed or further along. */
    public function isInstalled(): bool
    {
        return array_search($this->status, self::STATUSES, true) >= array_search('installed', self::STATUSES, true);
    }

    /** When it is next to be preserved; null when it needs no preservation (or is commissioned or not yet here). */
    public function preservationDueOn(): ?CarbonInterface
    {
        if (! $this->preservation_interval_days || in_array($this->status, ['ordered', 'commissioned'], true)) {
            return null;
        }

        return $this->last_preserved_at?->copy()->addDays($this->preservation_interval_days) ?? today();
    }

    public function preservationOverdue(?CarbonInterface $today = null): bool
    {
        $due = $this->preservationDueOn();

        return $due !== null && $due->lt(($today ?? today())->copy()->startOfDay());
    }
}
