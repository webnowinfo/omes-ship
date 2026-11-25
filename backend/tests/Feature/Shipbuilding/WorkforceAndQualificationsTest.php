<?php

namespace Tests\Feature\Shipbuilding;

use App\Models\Attachment;
use App\Models\Company;
use App\Models\User;
use App\Models\Worker;
use App\Shipbuilding\Models\QualificationType;
use App\Shipbuilding\Models\Trade;
use App\Shipbuilding\Models\WorkerProfile;
use App\Shipbuilding\Models\WorkerQualification;
use App\Shipbuilding\ShipbuildingServiceProvider;
use App\Support\ModuleRegistry;
use Carbon\Carbon;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Phase 0c: worker profiles and qualifications, with certificate scans. */
class WorkforceAndQualificationsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-25 09:00:00');
        $this->seed(RolesAndPermissionsSeeder::class);
        ModuleRegistry::toggle([ShipbuildingServiceProvider::TAB]);
        $this->admin = User::factory()->create();
        $this->admin->assignRole('Admin');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_a_profile_is_created_then_updated(): void
    {
        $worker = Worker::factory()->create();
        $welder = Trade::factory()->create(['name' => 'Welder']);
        $contractor = Company::create(['code' => 'BWELD', 'name' => 'Baltic Weld Sp. z o.o.', 'type' => Company::TYPE_SUPPLIER, 'is_active' => true]);

        $this->actingAs($this->admin)
            ->put("/admin/shipbuilding/workforce/{$worker->id}", ['trade_id' => $welder->id, 'badge_no' => 'B-1001', 'stay' => 1])
            ->assertSessionHasNoErrors()->assertSessionHas('success');

        $this->actingAs($this->admin)
            ->put("/admin/shipbuilding/workforce/{$worker->id}", ['trade_id' => $welder->id, 'contractor_company_id' => $contractor->id, 'badge_no' => 'B-1001'])
            ->assertSessionHasNoErrors();

        $this->assertSame(1, WorkerProfile::where('worker_id', $worker->id)->count());
        $this->assertSame($contractor->id, WorkerProfile::where('worker_id', $worker->id)->value('contractor_company_id'));
    }

    public function test_profile_validation(): void
    {
        WorkerProfile::factory()->create(['badge_no' => 'B-1']);
        $worker = Worker::factory()->create();

        $this->actingAs($this->admin)
            ->put("/admin/shipbuilding/workforce/{$worker->id}", ['trade_id' => 999999, 'contractor_company_id' => 999999, 'badge_no' => 'B-1'])
            ->assertSessionHasErrors(['trade_id', 'contractor_company_id', 'badge_no']);
    }

    public function test_the_workforce_rows_carry_trade_and_qualification_counts(): void
    {
        $welder = Trade::factory()->create(['name' => 'Welder']);
        $anna = Worker::factory()->create(['name' => 'Anna Nowak']);
        Worker::factory()->create(['name' => 'Bartosz Lis']);
        WorkerProfile::factory()->create(['worker_id' => $anna->id, 'trade_id' => $welder->id, 'badge_no' => 'Y-77']);
        WorkerQualification::factory()->create(['worker_id' => $anna->id, 'expires_at' => '2027-06-01']);
        WorkerQualification::factory()->create(['worker_id' => $anna->id, 'expires_at' => '2026-01-01']);

        $this->actingAs($this->admin)->get('/admin/shipbuilding/workforce')->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->component('shipbuilding/workforce/Index')->has('trades', 1));

        $rows = $this->actingAs($this->admin)->getJson('/admin/shipbuilding/workforce/rows?search=y-77')->assertOk();
        $rows->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.name', 'Anna Nowak')
            ->assertJsonPath('data.0.trade_name', 'Welder')
            ->assertJsonPath('data.0.qualifications.valid', 1)
            ->assertJsonPath('data.0.qualifications.expired', 1);

        $this->actingAs($this->admin)->getJson("/admin/shipbuilding/workforce/rows?filters[trade_id][eq]={$welder->id}")
            ->assertJsonPath('total', 1);
    }

    public function test_recording_a_qualification_fills_the_default_expiry(): void
    {
        $worker = Worker::factory()->create();
        $type = QualificationType::factory()->create(['default_validity_months' => 24]);

        $this->actingAs($this->admin)->post('/admin/shipbuilding/qualifications', [
            'worker_id' => $worker->id, 'qualification_type_id' => $type->id,
            'certificate_no' => 'DNV-9606-123', 'issued_by' => 'DNV', 'issued_at' => '2026-02-28', 'stay' => 1,
        ])->assertSessionHasNoErrors()->assertSessionHas('success');

        $qualification = WorkerQualification::firstOrFail();
        $this->assertSame('2028-02-28', $qualification->expires_at->toDateString());

        // An explicit expiry wins over the default.
        $this->actingAs($this->admin)->put("/admin/shipbuilding/qualifications/{$qualification->id}", [
            'worker_id' => $worker->id, 'qualification_type_id' => $type->id,
            'issued_at' => '2026-02-28', 'expires_at' => '2026-12-31',
        ])->assertSessionHasNoErrors();
        $this->assertSame('2026-12-31', $qualification->fresh()->expires_at->toDateString());
    }

    public function test_qualification_validation(): void
    {
        $worker = Worker::factory()->create();
        $type = QualificationType::factory()->create();

        $this->actingAs($this->admin)->post('/admin/shipbuilding/qualifications', [
            'worker_id' => $worker->id, 'qualification_type_id' => $type->id,
            'issued_at' => '2026-12-01', 'expires_at' => '2026-01-01',
        ])->assertSessionHasErrors(['issued_at', 'expires_at']);

        $this->actingAs($this->admin)->post('/admin/shipbuilding/qualifications', [])
            ->assertSessionHasErrors(['worker_id', 'qualification_type_id', 'issued_at']);
    }

    public function test_the_rows_filter_by_status_and_worker(): void
    {
        $worker = Worker::factory()->create(['name' => 'Celina Wrona']);
        WorkerQualification::factory()->create(['worker_id' => $worker->id, 'expires_at' => '2027-06-01']);
        WorkerQualification::factory()->create(['worker_id' => $worker->id, 'expires_at' => '2026-12-01']);
        WorkerQualification::factory()->create(['expires_at' => '2026-12-10']);

        $this->actingAs($this->admin)->get("/admin/shipbuilding/qualifications?worker={$worker->id}")
            ->assertInertia(fn (AssertableInertia $p) => $p->component('shipbuilding/qualifications/Index')->where('workerFilter', $worker->id));

        $expiring = $this->actingAs($this->admin)->getJson('/admin/shipbuilding/qualifications/rows?filters[status][eq]=expiring')->assertOk();
        $expiring->assertJsonPath('total', 2);
        $this->assertSame(['expiring', 'expiring'], array_column($expiring->json('data'), 'status'));

        $this->actingAs($this->admin)
            ->getJson("/admin/shipbuilding/qualifications/rows?filters[status][eq]=expiring&filters[worker_id][eq]={$worker->id}")
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.worker_name', 'Celina Wrona');

        // Default order: soonest expiry first.
        $all = $this->actingAs($this->admin)->getJson('/admin/shipbuilding/qualifications/rows')->json('data');
        $this->assertSame(['2026-12-01', '2026-12-10', '2027-06-01'], array_column($all, 'expires_at'));
    }

    public function test_a_certificate_is_uploaded_replaced_and_downloaded(): void
    {
        Storage::fake();
        $type = QualificationType::factory()->requiresDocument()->create();
        $qualification = WorkerQualification::factory()->create(['qualification_type_id' => $type->id]);
        $this->assertSame(WorkerQualification::STATUS_MISSING_DOCUMENT, $qualification->status());

        $url = "/admin/shipbuilding/qualifications/{$qualification->id}/certificate";

        $this->actingAs($this->admin)
            ->post($url, ['file' => UploadedFile::fake()->create('cert-1.pdf', 100, 'application/pdf')], ['Accept' => 'application/json'])
            ->assertOk();
        $first = $qualification->fresh()->certificate_attachment_id;
        $this->assertNotNull($first);
        $this->assertSame(WorkerQualification::STATUS_VALID, $qualification->fresh()->status());

        $this->actingAs($this->admin)
            ->post($url, ['file' => UploadedFile::fake()->image('cert-2.png')], ['Accept' => 'application/json'])
            ->assertOk();
        $second = $qualification->fresh()->certificate_attachment_id;
        $this->assertNotSame($first, $second);
        $this->assertSoftDeleted('attachments', ['id' => $first]);
        $this->assertSame(WorkerQualification::ATTACHMENT_ENTITY, Attachment::find($second)->entity_type);

        $this->actingAs($this->admin)->get($url)->assertOk()->assertDownload('cert-2.png');
    }

    public function test_certificate_upload_validation_and_missing_download(): void
    {
        Storage::fake();
        $qualification = WorkerQualification::factory()->create();
        $url = "/admin/shipbuilding/qualifications/{$qualification->id}/certificate";

        $this->actingAs($this->admin)
            ->postJson($url, ['file' => UploadedFile::fake()->create('macro.exe', 10)])
            ->assertStatus(422)->assertJsonValidationErrors('file');

        $this->actingAs($this->admin)->get($url)->assertNotFound();
    }

    public function test_deleting_a_qualification_is_soft(): void
    {
        $qualification = WorkerQualification::factory()->create();

        $this->actingAs($this->admin)
            ->delete("/admin/shipbuilding/qualifications/{$qualification->id}")
            ->assertSessionHas('success');

        $this->assertSoftDeleted('sb_worker_qualifications', ['id' => $qualification->id]);
    }

    public function test_operators_and_guests_cannot_reach_the_endpoints(): void
    {
        $operator = User::factory()->create();
        $operator->assignRole('Operator');
        $qualification = WorkerQualification::factory()->create();

        $this->actingAs($operator)->getJson('/admin/shipbuilding/qualifications/rows')->assertForbidden();
        $this->actingAs($operator)->delete("/admin/shipbuilding/qualifications/{$qualification->id}")->assertForbidden();
        $this->actingAs($operator)->getJson('/admin/shipbuilding/workforce/rows')->assertForbidden();

        auth()->logout();
        $this->getJson('/admin/shipbuilding/qualifications/rows')->assertUnauthorized();
    }
}
