<?php

namespace App\Shipbuilding\Models;

use App\Models\Concerns\HasTenant;
use App\Models\Concerns\SoftDeletesWithAudit;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line of an ITP: the activity, its reference and acceptance criteria,
 * and per party (yard QC, owner, class) H hold, W witness, R document
 * review, S surveillance or nothing.
 */
class ItpItem extends Model
{
    use HasFactory;
    use HasTenant;
    use SoftDeletesWithAudit;

    public const PARTIES = ['yard_qc', 'owner', 'class'];

    public const INVOLVEMENTS = ['H', 'W', 'R', 'S'];

    /** Involvements that call the party to the inspection (surveillance is unannounced). */
    public const CALLED = ['H', 'W', 'R'];

    protected $table = 'sb_itp_items';

    protected $fillable = ['itp_template_id', 'sort_order', 'activity', 'reference', 'acceptance_criteria', 'yard_qc', 'owner', 'class', 'notice_hours', 'step_name'];

    protected function casts(): array
    {
        return ['sort_order' => 'integer', 'notice_hours' => 'integer'];
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(ItpTemplate::class, 'itp_template_id')->withTrashed();
    }

    /** party => involvement, for the parties called to the inspection. @return array<string, string> */
    public function calledParties(): array
    {
        $called = [];
        foreach (self::PARTIES as $party) {
            if (in_array($this->{$party}, self::CALLED, true)) {
                $called[$party] = $this->{$party};
            }
        }

        return $called;
    }

    public function isHoldPoint(): bool
    {
        return in_array('H', [$this->yard_qc, $this->owner, $this->class], true);
    }

    /** `H/W/–` — yard QC / owner / class. */
    public function code(): string
    {
        return implode('/', array_map(fn ($p) => $this->{$p} ?? '–', self::PARTIES));
    }
}
