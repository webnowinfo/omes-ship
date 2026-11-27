<?php

namespace App\Shipbuilding\Models;

use App\Models\Concerns\HasTenant;
use App\Models\Concerns\SoftDeletesWithAudit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One check of a test procedure: a yes/no, a measured value within limits, or a text. */
class TestProcedureItem extends Model
{
    use HasTenant;
    use SoftDeletesWithAudit;

    public const VALUE_TYPES = ['boolean', 'number', 'text'];

    /** Columns copied into a test's results when the test is created. */
    public const FROZEN = ['sort_order', 'description', 'acceptance_criteria', 'value_type', 'unit', 'min', 'max', 'witness_owner', 'witness_class'];

    protected $table = 'sb_test_procedure_items';

    protected $attributes = ['value_type' => 'boolean', 'witness_owner' => false, 'witness_class' => false];

    protected $fillable = ['test_procedure_id', ...self::FROZEN];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'min' => 'decimal:4',
            'max' => 'decimal:4',
            'witness_owner' => 'boolean',
            'witness_class' => 'boolean',
        ];
    }

    public function procedure(): BelongsTo
    {
        return $this->belongsTo(TestProcedure::class, 'test_procedure_id')->withTrashed();
    }
}
