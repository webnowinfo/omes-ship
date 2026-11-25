<?php

namespace Tests\Feature\Shipbuilding;

use App\Models\User;
use App\Shipbuilding\Models\QualificationType;
use App\Shipbuilding\Models\Trade;
use App\Shipbuilding\Models\WorkerProfile;
use App\Shipbuilding\Models\WorkerQualification;
use App\Shipbuilding\ShipbuildingServiceProvider;
use App\Support\ModuleRegistry;
use App\Support\SoftDeleteRegistry;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Phase 0c dictionaries: trades and qualification types. */
class WorkforceDictionariesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        ModuleRegistry::toggle([ShipbuildingServiceProvider::TAB]);
        $this->admin = User::factory()->create();
        $this->admin->assignRole('Admin');
    }

    public function test_the_lists_render_for_an_admin(): void
    {
        Trade::factory()->create(['name' => 'Welder']);
        QualificationType::factory()->create(['name' => 'Welder ISO 9606-1']);

        $this->actingAs($this->admin)->get('/admin/shipbuilding/trades')->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->component('shipbuilding/trades/Index')->has('trades', 1));
        $this->actingAs($this->admin)->get('/admin/shipbuilding/qualification-types')->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->component('shipbuilding/qualification-types/Index')
                ->has('types', 1)->where('categories', QualificationType::CATEGORIES));
    }

    public function test_access_follows_the_shipbuilding_tab(): void
    {
        $supervisor = User::factory()->create();
        $supervisor->assignRole('Supervisor');
        $operator = User::factory()->create();
        $operator->assignRole('Operator');

        $this->actingAs($supervisor)->get('/admin/shipbuilding/trades')->assertForbidden();
        $this->actingAs($supervisor)->post('/admin/shipbuilding/trades', ['code' => 'W', 'name' => 'Welder'])->assertForbidden();
        $this->actingAs($operator)->get('/admin/shipbuilding/qualification-types')->assertForbidden();

        $supervisor->givePermissionTo('tab:shipbuilding');
        $this->actingAs($supervisor->fresh())->post('/admin/shipbuilding/trades', ['code' => 'W', 'name' => 'Welder', 'is_active' => true])
            ->assertRedirect();
        $this->assertDatabaseHas('sb_trades', ['code' => 'W']);

        auth()->logout();
        $this->get('/admin/shipbuilding/trades')->assertRedirect(route('login'));
    }

    public function test_trade_crud_with_soft_delete_and_code_reuse(): void
    {
        $this->actingAs($this->admin)
            ->post('/admin/shipbuilding/trades', ['code' => 'FIT', 'name' => 'Fitter', 'is_active' => true, 'stay' => 1])
            ->assertRedirect()->assertSessionHas('success');
        $trade = Trade::where('code', 'FIT')->firstOrFail();

        $this->actingAs($this->admin)
            ->post('/admin/shipbuilding/trades', ['code' => 'FIT', 'name' => 'Another'])
            ->assertSessionHasErrors('code');

        $this->actingAs($this->admin)
            ->put("/admin/shipbuilding/trades/{$trade->id}", ['code' => 'FIT', 'name' => 'Ship fitter', 'is_active' => true])
            ->assertSessionHasNoErrors();
        $this->assertSame('Ship fitter', $trade->fresh()->name);

        $this->actingAs($this->admin)->post("/admin/shipbuilding/trades/{$trade->id}/toggle-active");
        $this->assertFalse($trade->fresh()->is_active);

        $this->actingAs($this->admin)->delete("/admin/shipbuilding/trades/{$trade->id}")->assertSessionHas('success');
        $this->assertSoftDeleted('sb_trades', ['id' => $trade->id]);
        $this->assertNotNull($trade->fresh()->deleted_by_id);

        // The code is free again once the old row is in the trash.
        $this->actingAs($this->admin)
            ->post('/admin/shipbuilding/trades', ['code' => 'FIT', 'name' => 'Fitter'])
            ->assertSessionHasNoErrors();
    }

    public function test_a_trade_in_use_cannot_be_deleted(): void
    {
        $profile = WorkerProfile::factory()->create();

        $this->actingAs($this->admin)
            ->delete("/admin/shipbuilding/trades/{$profile->trade_id}")
            ->assertSessionHas('error');

        $this->assertNotSoftDeleted('sb_trades', ['id' => $profile->trade_id]);
    }

    public function test_trade_validation(): void
    {
        $this->actingAs($this->admin)
            ->post('/admin/shipbuilding/trades', ['code' => str_repeat('X', 51), 'name' => ''])
            ->assertSessionHasErrors(['code', 'name']);
    }

    public function test_qualification_type_crud_and_validation(): void
    {
        $this->actingAs($this->admin)->post('/admin/shipbuilding/qualification-types', [
            'code' => 'NDT_UT2', 'name' => 'UT level 2', 'category' => 'ndt',
            'default_validity_months' => 60, 'warning_days' => 45, 'requires_document' => true, 'is_active' => true,
        ])->assertSessionHasNoErrors();

        $type = QualificationType::where('code', 'NDT_UT2')->firstOrFail();
        $this->assertTrue($type->requires_document);
        $this->assertSame(60, $type->default_validity_months);

        $this->actingAs($this->admin)->post('/admin/shipbuilding/qualification-types', [
            'code' => 'X', 'name' => 'X', 'category' => 'astrology', 'warning_days' => 400, 'default_validity_months' => 0,
        ])->assertSessionHasErrors(['category', 'warning_days', 'default_validity_months']);

        $this->actingAs($this->admin)->delete("/admin/shipbuilding/qualification-types/{$type->id}")->assertSessionHas('success');
        $this->assertSoftDeleted('sb_qualification_types', ['id' => $type->id]);
    }

    public function test_a_qualification_type_in_use_cannot_be_deleted(): void
    {
        $qualification = WorkerQualification::factory()->create();

        $this->actingAs($this->admin)
            ->delete("/admin/shipbuilding/qualification-types/{$qualification->qualification_type_id}")
            ->assertSessionHas('error');

        $this->assertNotSoftDeleted('sb_qualification_types', ['id' => $qualification->qualification_type_id]);
    }

    public function test_deletable_entities_join_the_trash(): void
    {
        foreach (['sb_trades', 'sb_qualification_types', 'sb_worker_qualifications'] as $table) {
            $this->assertTrue(SoftDeleteRegistry::isSoftDeletable($table), "{$table} is not in the soft-delete registry.");
        }
    }
}
