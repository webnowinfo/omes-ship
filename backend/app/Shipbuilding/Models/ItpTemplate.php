<?php

namespace App\Shipbuilding\Models;

use App\Models\Concerns\HasTenant;
use App\Models\Concerns\SoftDeletesWithAudit;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** An inspection and test plan for one stage and discipline, e.g. ITP-HULL-BLOCK. */
class ItpTemplate extends Model
{
    use HasFactory;
    use HasTenant;
    use SoftDeletesWithAudit;

    protected $table = 'sb_itp_templates';

    protected $fillable = ['code', 'name', 'stage', 'discipline', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function softDeleteCascades(): array
    {
        return [[ItpItem::class, 'itp_template_id']];
    }

    public function items(): HasMany
    {
        return $this->hasMany(ItpItem::class)->orderBy('sort_order')->orderBy('id');
    }
}
