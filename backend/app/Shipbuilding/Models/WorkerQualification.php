<?php

namespace App\Shipbuilding\Models;

use App\Casts\CalendarDate;
use App\Models\Attachment;
use App\Models\Concerns\HasTenant;
use App\Models\Concerns\SoftDeletesWithAudit;
use App\Models\Worker;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A qualification a worker holds: certificate number, issuer, issue and expiry
 * dates, and the certificate scan.
 *
 * Its status is derived, never stored, so it cannot go stale overnight:
 *
 *   expired           `expires_at` is before today (the certificate is good
 *                     through its expiry day)
 *   missing_document  the type requires a scan and none is attached
 *   expiring          expires within the type's `warning_days`
 *   valid             none of the above
 *
 * Checked in that order: an expired certificate is expired whether or not its
 * scan is on file. `status()` answers for one row; `scopeWhereStatus()` asks
 * the same question in SQL, so a server-side list can filter by it.
 */
class WorkerQualification extends Model
{
    use HasFactory;
    use HasTenant;
    use SoftDeletesWithAudit;

    public const STATUS_VALID = 'valid';

    public const STATUS_EXPIRING = 'expiring';

    public const STATUS_EXPIRED = 'expired';

    public const STATUS_MISSING_DOCUMENT = 'missing_document';

    public const STATUSES = [
        self::STATUS_VALID,
        self::STATUS_EXPIRING,
        self::STATUS_EXPIRED,
        self::STATUS_MISSING_DOCUMENT,
    ];

    /** `attachments.entity_type` of a certificate scan. */
    public const ATTACHMENT_ENTITY = 'sb_worker_qualification';

    protected $table = 'sb_worker_qualifications';

    protected $fillable = [
        'worker_id', 'qualification_type_id', 'certificate_no', 'issued_by', 'issued_at', 'expires_at', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'issued_at' => CalendarDate::class,
            'expires_at' => CalendarDate::class,
        ];
    }

    public function worker(): BelongsTo
    {
        return $this->belongsTo(Worker::class);
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(QualificationType::class, 'qualification_type_id')->withTrashed();
    }

    /** What a welding qualification covers (Phase 3a); null for other categories. */
    public function welderScope(): HasOne
    {
        return $this->hasOne(WelderScope::class);
    }

    public function certificate(): BelongsTo
    {
        return $this->belongsTo(Attachment::class, 'certificate_attachment_id');
    }

    public function status(?CarbonInterface $today = null): string
    {
        $today = ($today ?? today())->copy()->startOfDay();
        $expires = $this->expires_at?->copy()->startOfDay();

        if ($expires && $expires->lt($today)) {
            return self::STATUS_EXPIRED;
        }

        if ($this->type?->requires_document && $this->certificate_attachment_id === null) {
            return self::STATUS_MISSING_DOCUMENT;
        }

        if ($expires && $expires->lte($today->copy()->addDays($this->type?->warning_days ?? 0))) {
            return self::STATUS_EXPIRING;
        }

        return self::STATUS_VALID;
    }

    /**
     * Rows whose derived status is `$status`, in SQL.
     *
     * The warning window differs per type, so "expiring" is one date range per
     * type — the types are a short dictionary, and this keeps the query free of
     * driver-specific date arithmetic.
     */
    public function scopeWhereStatus(Builder $query, string $status, ?CarbonInterface $today = null): Builder
    {
        $today = ($today ?? today())->toDateString();
        // Qualified, so the scope keeps working on a query joined to other tables.
        $col = fn (string $column) => $this->qualifyColumn($column);

        $notExpired = fn (Builder $q) => $q->whereNull($col('expires_at'))->orWhereDate($col('expires_at'), '>=', $today);
        $missingDocument = fn (Builder $q) => $q->whereNull($col('certificate_attachment_id'))
            ->whereIn($col('qualification_type_id'), QualificationType::withTrashed()->where('requires_document', true)->select('id'));
        // `whereNotNull` inside each branch matters: without it a row with no
        // expiry compares NULL, and NOT(NULL) would drop it from "valid" too.
        $expiringWindow = function (Builder $q) use ($today, $col) {
            $q->whereIn($col('qualification_type_id'), []); // starts false; each type ORs in
            foreach (QualificationType::withTrashed()->get(['id', 'warning_days']) as $type) {
                $until = Carbon::parse($today)->addDays($type->warning_days)->toDateString();
                $q->orWhere(fn (Builder $w) => $w->where($col('qualification_type_id'), $type->id)
                    ->whereNotNull($col('expires_at'))
                    ->whereDate($col('expires_at'), '>=', $today)
                    ->whereDate($col('expires_at'), '<=', $until));
            }
        };

        return match ($status) {
            self::STATUS_EXPIRED => $query->whereDate($col('expires_at'), '<', $today),
            self::STATUS_MISSING_DOCUMENT => $query->where($notExpired)->where($missingDocument),
            self::STATUS_EXPIRING => $query->where($notExpired)->whereNot($missingDocument)->where($expiringWindow),
            self::STATUS_VALID => $query->where($notExpired)->whereNot($missingDocument)->whereNot($expiringWindow),
            default => $query->whereIn($this->getQualifiedKeyName(), []),
        };
    }
}
