<?php

namespace App\Shipbuilding\Models;

use App\Models\Attachment;
use App\Models\Concerns\HasTenant;
use App\Models\Concerns\SoftDeletesWithAudit;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A procedure qualification record: the welded and tested coupon one or more WPS rest on. */
class Pqr extends Model
{
    use HasFactory;
    use HasTenant;
    use SoftDeletesWithAudit;

    /** `attachments.entity_type` of the PQR report. */
    public const ATTACHMENT_ENTITY = 'sb_pqr_report';

    protected $table = 'sb_pqrs';

    protected $fillable = ['code', 'standard', 'process', 'joint_type', 'material_group', 'thickness_mm', 'tested_at', 'witnessed_by', 'notes'];

    protected function casts(): array
    {
        return ['tested_at' => 'date', 'thickness_mm' => 'decimal:2'];
    }

    public function wps(): HasMany
    {
        return $this->hasMany(Wps::class);
    }

    public function report(): BelongsTo
    {
        return $this->belongsTo(Attachment::class, 'report_attachment_id');
    }
}
