<?php

namespace App\Shipbuilding\Models;

use App\Casts\CalendarDate;
use App\Models\Company;
use App\Models\Concerns\HasTenant;
use App\Models\Concerns\SoftDeletesWithAudit;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A ship, registered independently of any project: the yard's own newbuilds
 * from contract onwards, and other yards' ships that come in for repair —
 * which come back many times, each visit a project of its own.
 */
class Vessel extends Model
{
    use HasFactory;
    use HasTenant;
    use SoftDeletesWithAudit;

    protected $table = 'sb_vessels';

    protected $fillable = [
        'name', 'hull_no', 'imo_no', 'vessel_type_id', 'owner_company_id', 'class_society', 'class_notation', 'flag',
        'loa_m', 'beam_m', 'depth_m', 'design_draft_m', 'lightship_t', 'dwt_t', 'gt', 'built_by_us', 'delivered_at',
    ];

    protected function casts(): array
    {
        return [
            'loa_m' => 'decimal:2',
            'beam_m' => 'decimal:2',
            'depth_m' => 'decimal:2',
            'design_draft_m' => 'decimal:2',
            'lightship_t' => 'decimal:2',
            'dwt_t' => 'decimal:2',
            'gt' => 'integer',
            'built_by_us' => 'boolean',
            'delivered_at' => CalendarDate::class,
        ];
    }

    /** "NB-118 Nordic Trader", "NB-122", or the IMO number for a visiting ship. */
    public function displayName(): string
    {
        $label = trim(implode(' ', array_filter([$this->hull_no, $this->name])));

        return $label !== '' ? $label : ($this->imo_no ? "IMO {$this->imo_no}" : "#{$this->id}");
    }

    /**
     * IMO ship identification number: seven digits, the last a check digit —
     * the first six multiplied by 7, 6, 5, 4, 3, 2, summed, modulo 10.
     */
    public static function isValidImo(string $imo): bool
    {
        if (! preg_match('/^\d{7}$/', $imo)) {
            return false;
        }

        $sum = 0;
        for ($i = 0; $i < 6; $i++) {
            $sum += (int) $imo[$i] * (7 - $i);
        }

        return $sum % 10 === (int) $imo[6];
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(VesselType::class, 'vessel_type_id')->withTrashed();
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'owner_company_id');
    }

    public function projects(): HasMany
    {
        return $this->hasMany(Project::class);
    }
}
