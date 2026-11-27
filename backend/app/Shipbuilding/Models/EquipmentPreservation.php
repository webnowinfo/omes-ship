<?php

namespace App\Shipbuilding\Models;

use App\Models\Concerns\HasTenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One preservation round of a piece of equipment: the record, never edited. */
class EquipmentPreservation extends Model
{
    use HasTenant;

    protected $table = 'sb_equipment_preservations';

    protected $fillable = ['equipment_id', 'preserved_on', 'preserved_by_id', 'note'];

    protected function casts(): array
    {
        return ['preserved_on' => 'date'];
    }

    public function preservedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'preserved_by_id');
    }
}
