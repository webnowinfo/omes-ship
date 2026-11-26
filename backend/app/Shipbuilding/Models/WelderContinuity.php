<?php

namespace App\Shipbuilding\Models;

use App\Models\Concerns\HasTenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One six-monthly continuity confirmation of a welder scope (ISO 9606-1 §9.2). */
class WelderContinuity extends Model
{
    use HasTenant;

    protected $table = 'sb_welder_continuity';

    protected $fillable = ['welder_scope_id', 'confirmed_on', 'confirmed_by_id', 'note'];

    protected function casts(): array
    {
        return ['confirmed_on' => 'date'];
    }

    public function confirmedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by_id');
    }
}
