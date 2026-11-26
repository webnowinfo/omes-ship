<?php

namespace App\Shipbuilding\Models;

use App\Models\Concerns\HasTenant;
use App\Models\Concerns\SoftDeletesWithAudit;
use App\Models\Material;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What a steel stock item is: form, grade, thickness, standard size, profile
 * designation — and the EN 10204 certificate its lots need before release.
 */
class SteelSpec extends Model
{
    use HasFactory;
    use HasTenant;
    use SoftDeletesWithAudit;

    public const FORMS = ['plate', 'profile', 'pipe', 'bar'];

    /** EN 10204 inspection documents, weakest first. */
    public const CERTIFICATES = ['2.2', '3.1', '3.2'];

    /**
     * ISO/TR 15608 group of the common hull and piping grades: normal-strength
     * ship steel and S235 / P235 are group 1.1 (ReH ≤ 275 MPa), higher-strength
     * ship steel and S355 group 1.2 (275–360 MPa), extra-high-strength 1.3.
     */
    public const GRADE_GROUPS = [
        'A' => '1.1', 'B' => '1.1', 'D' => '1.1', 'E' => '1.1', 'S235' => '1.1', 'S275' => '1.1', 'P235GH' => '1.1', 'P265GH' => '1.1',
        'AH32' => '1.2', 'DH32' => '1.2', 'EH32' => '1.2', 'AH36' => '1.2', 'DH36' => '1.2', 'EH36' => '1.2', 'FH36' => '1.2', 'S355' => '1.2', 'P355GH' => '1.2',
        'AH40' => '1.3', 'DH40' => '1.3', 'EH40' => '1.3', 'FH40' => '1.3', 'S420' => '2.1', 'S460' => '2.1',
    ];

    public static function groupForGrade(?string $grade): ?string
    {
        return $grade === null ? null : (self::GRADE_GROUPS[strtoupper(trim($grade))] ?? null);
    }

    protected $table = 'sb_steel_specs';

    protected $fillable = ['material_id', 'form', 'grade', 'thickness_mm', 'std_width_mm', 'std_length_mm', 'profile_designation', 'required_certificate'];

    protected function casts(): array
    {
        return [
            'thickness_mm' => 'decimal:2',
            'std_width_mm' => 'decimal:1',
            'std_length_mm' => 'decimal:1',
        ];
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }

    /** Whether a certificate of `$type` meets `$required` (3.2 meets 3.1, not the other way round). */
    public static function certificateMeets(?string $type, ?string $required): bool
    {
        if ($required === null) {
            return true;
        }

        return $type !== null && array_search($type, self::CERTIFICATES, true) >= array_search($required, self::CERTIFICATES, true);
    }
}
