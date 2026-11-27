<?php

namespace App\Shipbuilding\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One item of a test, frozen from the procedure, with what was found. It
 * lives and goes with its test (no delete of its own).
 */
class TestResult extends Model
{
    protected $table = 'sb_test_results';

    protected $fillable = ['test_id', ...TestProcedureItem::FROZEN];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'min' => 'decimal:4',
            'max' => 'decimal:4',
            'witness_owner' => 'boolean',
            'witness_class' => 'boolean',
            'is_passed' => 'boolean',
            'recorded_at' => 'datetime',
        ];
    }

    public function test(): BelongsTo
    {
        return $this->belongsTo(SystemTest::class, 'test_id')->withTrashed();
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by_id');
    }

    public function isRecorded(): bool
    {
        return $this->is_passed !== null;
    }

    /** "0.5–6 bar", "≥ 1 MΩ", "≤ 85 dB(A)" */
    public function limits(): ?string
    {
        $fmt = fn ($v) => rtrim(rtrim(number_format((float) $v, 4, '.', ''), '0'), '.');
        $unit = $this->unit ? " {$this->unit}" : '';

        return match (true) {
            $this->min !== null && $this->max !== null => $fmt($this->min).'–'.$fmt($this->max).$unit,
            $this->min !== null => '≥ '.$fmt($this->min).$unit,
            $this->max !== null => '≤ '.$fmt($this->max).$unit,
            default => null,
        };
    }
}
