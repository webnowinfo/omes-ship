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
