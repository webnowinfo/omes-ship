<?php

namespace App\Shipbuilding\Models;

use App\Models\Concerns\HasTenant;
use App\Models\Concerns\SoftDeletesWithAudit;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Something a worker can be certified for: a welder approval, an NDT level,
 * rigging, crane operation, confined-space entry, fire watch.
 */
class QualificationType extends Model
{
    use HasFactory;
    use HasTenant;
    use SoftDeletesWithAudit;

    public const CATEGORY_WELDING = 'welding';

    public const CATEGORY_NDT = 'ndt';

    public const CATEGORY_LIFTING = 'lifting';

    public const CATEGORY_SAFETY = 'safety';

    public const CATEGORY_OTHER = 'other';

    public const CATEGORIES = [
        self::CATEGORY_WELDING,
        self::CATEGORY_NDT,
        self::CATEGORY_LIFTING,
        self::CATEGORY_SAFETY,
        self::CATEGORY_OTHER,
    ];

    protected $table = 'sb_qualification_types';

    protected $fillable = [
        'code', 'name', 'category', 'default_validity_months', 'warning_days', 'requires_document', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'default_validity_months' => 'integer',
            'warning_days' => 'integer',
            'requires_document' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function qualifications(): HasMany
    {
        return $this->hasMany(WorkerQualification::class);
    }
}
