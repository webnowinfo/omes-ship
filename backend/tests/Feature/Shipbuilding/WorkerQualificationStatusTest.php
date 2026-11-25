<?php

namespace Tests\Feature\Shipbuilding;

use App\Models\Attachment;
use App\Models\Worker;
use App\Shipbuilding\Models\QualificationType;
use App\Shipbuilding\Models\WorkerQualification;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A qualification's status is derived from its dates, its type's warning
 * window and whether the scan is on file. The PHP answer (status()) drives
 * what the list shows; the SQL answer (whereStatus) drives the status filter.
 * They must never disagree.
 */
class WorkerQualificationStatusTest extends TestCase
{
    use RefreshDatabase;

    private Carbon $today;

    protected function setUp(): void
    {
        parent::setUp();
        $this->today = Carbon::parse('2026-11-25');
        Carbon::setTestNow($this->today);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @return array<string, WorkerQualification> label => row, with the status each must have */
    private function matrix(): array
    {
        $plain = QualificationType::factory()->create(['warning_days' => 30]);
        $documented = QualificationType::factory()->requiresDocument()->create(['warning_days' => 14]);
        $worker = Worker::factory()->create();
        $scan = Attachment::create(['entity_type' => 'test', 'entity_id' => 1, 'original_name' => 'c.pdf', 'storage_path' => 'x/c.pdf']);

        $make = fn (QualificationType $type, ?string $expires, bool $withScan = false) => tap(
            WorkerQualification::factory()->create([
                'worker_id' => $worker->id,
                'qualification_type_id' => $type->id,
                'issued_at' => '2025-01-01',
                'expires_at' => $expires,
            ]),
            fn ($q) => $withScan ? $q->forceFill(['certificate_attachment_id' => $scan->id])->save() : null,
        );

        return [
            'valid: no expiry' => [$make($plain, null), WorkerQualification::STATUS_VALID],
            'valid: expiry beyond the window' => [$make($plain, '2027-03-01'), WorkerQualification::STATUS_VALID],
            'expiring: last day of the window' => [$make($plain, '2026-12-25'), WorkerQualification::STATUS_EXPIRING],
            'expiring: expires today' => [$make($plain, '2026-11-25'), WorkerQualification::STATUS_EXPIRING],
            'expired: yesterday' => [$make($plain, '2026-11-24'), WorkerQualification::STATUS_EXPIRED],
            'window is per type: 20 days out on a 14-day type' => [$make($documented, '2026-12-15', true), WorkerQualification::STATUS_VALID],
            'expiring: 10 days out on a 14-day type' => [$make($documented, '2026-12-05', true), WorkerQualification::STATUS_EXPIRING],
            'missing document beats expiring' => [$make($documented, '2026-12-05'), WorkerQualification::STATUS_MISSING_DOCUMENT],
            'missing document with no expiry' => [$make($documented, null), WorkerQualification::STATUS_MISSING_DOCUMENT],
            'expired beats missing document' => [$make($documented, '2026-01-01'), WorkerQualification::STATUS_EXPIRED],
        ];
    }

    public function test_status_in_php_and_in_sql_agree_on_every_case(): void
    {
        $matrix = $this->matrix();

        foreach ($matrix as $label => [$qualification, $expected]) {
            $this->assertSame($expected, $qualification->fresh()->status(), "status(): {$label}");
        }

        foreach (WorkerQualification::STATUSES as $status) {
            $expectedIds = collect($matrix)->filter(fn ($case) => $case[1] === $status)->map(fn ($case) => $case[0]->id)->sort()->values()->all();
            $actualIds = WorkerQualification::whereStatus($status)->pluck('id')->sort()->values()->all();

            $this->assertSame($expectedIds, $actualIds, "whereStatus('{$status}')");
        }
    }

    public function test_every_row_has_exactly_one_status_in_sql(): void
    {
        $this->matrix();

        $total = collect(WorkerQualification::STATUSES)->sum(fn ($s) => WorkerQualification::whereStatus($s)->count());

        $this->assertSame(WorkerQualification::count(), $total);
    }
}
