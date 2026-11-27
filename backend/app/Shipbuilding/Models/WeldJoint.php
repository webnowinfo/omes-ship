<?php

namespace App\Shipbuilding\Models;

use App\Models\Concerns\HasTenant;
use App\Models\Concerns\SoftDeletesWithAudit;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A weld on the weld map of a hull unit (large table: paginated).
 *
 * planned → fitted → welded → vt_accepted (NDT still to come) or accepted;
 * a rejected visual or NDT examination sends it to `repair` (repair_count
 * R1, R2, …) and the repair weld back to `welded`. Phase 3c moves it through
 * `ndt_pending`.
 */
class WeldJoint extends Model
{
    use HasFactory;
    use HasTenant;
    use SoftDeletesWithAudit;

    public const STATUSES = ['planned', 'fitted', 'welded', 'vt_accepted', 'ndt_pending', 'accepted', 'repair'];

    /** NDT methods (ISO 17635 family); VT is always 100 %. */
    public const NDT_METHODS = ['VT', 'MT', 'PT', 'UT', 'PAUT', 'RT'];

    protected $table = 'sb_weld_joints';

    protected $attributes = ['status' => 'planned'];

    protected $fillable = [
        'project_id', 'hull_unit_id', 'spool_id', 'joint_no', 'drawing_no', 'drawing_revision', 'joint_type', 'part_a_id', 'part_b_id',
        'material_group', 'thickness_mm', 'length_mm', 'position', 'wps_id', 'ndt_requirements',
    ];

    protected function casts(): array
    {
        return [
            'ndt_requirements' => 'array',
            'thickness_mm' => 'decimal:2',
            'length_mm' => 'decimal:1',
            'repair_count' => 'integer',
            'fitted_at' => 'datetime',
            'accepted_at' => 'datetime',
        ];
    }

    public function softDeleteCascades(): array
    {
        return [[WeldRecord::class, 'weld_joint_id']];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function hullUnit(): BelongsTo
    {
        return $this->belongsTo(HullUnit::class)->withTrashed();
    }

    public function spool(): BelongsTo
    {
        return $this->belongsTo(PipeSpool::class, 'spool_id')->withTrashed();
    }

    public function partA(): BelongsTo
    {
        return $this->belongsTo(Part::class, 'part_a_id')->withTrashed();
    }

    public function partB(): BelongsTo
    {
        return $this->belongsTo(Part::class, 'part_b_id')->withTrashed();
    }

    public function wps(): BelongsTo
    {
        return $this->belongsTo(Wps::class)->withTrashed();
    }

    public function records(): HasMany
    {
        return $this->hasMany(WeldRecord::class)->orderBy('welded_at');
    }

    /** The material group: entered, else the steel group of the parts it joins (the higher one). */
    public function effectiveMaterialGroup(): ?string
    {
        if (filled($this->material_group)) {
            return $this->material_group;
        }
        $groups = collect([$this->partA, $this->partB])->filter()
            ->map(fn (Part $p) => SteelSpec::groupForGrade(SteelSpec::where('material_id', $p->material_id)->value('grade')))
            ->filter()->sort(SORT_NATURAL);

        return $groups->last();
    }

    /** The thickness: entered, else the thinner of the parts it joins. */
    public function effectiveThickness(): ?float
    {
        if ($this->thickness_mm !== null) {
            return (float) $this->thickness_mm;
        }
        $t = collect([$this->partA?->thickness_mm, $this->partB?->thickness_mm])->filter(fn ($v) => $v !== null)->map(fn ($v) => (float) $v);

        return $t->isEmpty() ? null : $t->min();
    }

    /** NDT methods other than VT this joint still has to pass. */
    public function needsNdt(): bool
    {
        return collect($this->ndt_requirements ?? [])->contains(fn ($r) => ($r['method'] ?? 'VT') !== 'VT' && (float) ($r['extent_pct'] ?? 0) > 0);
    }

    /** `UT 10 % · VT 100 %` */
    public static function ndtLabel(?array $requirements): string
    {
        return collect($requirements ?? [])->map(fn ($r) => ($r['method'] ?? '?').' '.rtrim(rtrim(number_format((float) ($r['extent_pct'] ?? 0), 1, '.', ''), '0'), '.').' %')->implode(' · ');
    }
}
