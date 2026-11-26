<?php

namespace App\Shipbuilding\Models;

use App\Models\Concerns\HasTenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One party called to an inspection, and its signed result. */
class InspectionRequestParty extends Model
{
    use HasTenant;

    protected $table = 'sb_inspection_request_parties';

    protected $fillable = ['inspection_request_id', 'party', 'involvement', 'result', 'comments', 'signed_by_id', 'signed_at', 'signed_on_behalf'];

    protected function casts(): array
    {
        return ['signed_at' => 'datetime', 'signed_on_behalf' => 'boolean'];
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(InspectionRequest::class, 'inspection_request_id')->withTrashed();
    }

    public function signedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'signed_by_id');
    }
}
