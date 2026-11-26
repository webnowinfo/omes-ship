<?php

namespace Tests\Feature\Shipbuilding;

use App\Models\Material;
use App\Models\MaterialLot;
use App\Models\User;
use App\Shipbuilding\Importers\SteelLotImporter;
use App\Shipbuilding\Models\SteelLotDetail;
use App\Shipbuilding\Models\SteelSpec;
use App\Shipbuilding\ShipbuildingServiceProvider;
use App\Support\ModuleRegistry;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Phase 2B-b: steel grades, heat numbers and certificates, and the release rule. */
class SteelTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Material $plate;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        ModuleRegistry::toggle([ShipbuildingServiceProvider::TAB]);
        $this->admin = User::factory()->create();
        $this->admin->assignRole('Admin');
        $this->plate = Material::factory()->create(['code' => 'MAT-PL-AH36-12']);
        SteelSpec::factory()->create(['material_id' => $this->plate->id, 'grade' => 'AH36', 'required_certificate' => '3.2']);
    }

    private function lot(array $attributes = []): MaterialLot
    {
        return MaterialLot::factory()->create(['material_id' => $this->plate->id, 'status' => MaterialLot::STATUS_RECEIVED, ...$attributes]);
    }

    private function details(MaterialLot $lot, ?string $heat, ?string $cert): void
    {
        SteelLotDetail::updateOrCreate(['material_lot_id' => $lot->id], ['heat_no' => $heat, 'certificate_type' => $cert]);
    }

    private function assertReleaseRefused(MaterialLot $lot, string $needle): void
    {
        try {
            $lot->update(['status' => MaterialLot::STATUS_RELEASED]);
            $this->fail('The release should have been refused.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString($needle, $e->errors()['status'][0]);
        }
        $this->assertSame(MaterialLot::STATUS_RECEIVED, $lot->fresh()->status);
    }

    public function test_certificate_strength_order(): void
    {
        $this->assertTrue(SteelSpec::certificateMeets('3.2', '3.1'));
        $this->assertTrue(SteelSpec::certificateMeets('3.1', '3.1'));
        $this->assertFalse(SteelSpec::certificateMeets('3.1', '3.2'));
        $this->assertFalse(SteelSpec::certificateMeets(null, '2.2'));
        $this->assertTrue(SteelSpec::certificateMeets(null, null));
    }

    public function test_a_lot_without_heat_or_with_a_weaker_certificate_is_not_released(): void
    {
        $lot = $this->lot(['lot_number' => 'HEAT-AH36-7A2350']);
        $this->assertReleaseRefused($lot, 'has no heat number');

        $this->details($lot, '7A2350', '3.1');
        $this->assertReleaseRefused($lot, 'AH36 needs an EN 10204 3.2 certificate; HEAT-AH36-7A2350 has 3.1.');

        $this->details($lot, '7A2350', '3.2');
        $lot->update(['status' => MaterialLot::STATUS_RELEASED]);
        $this->assertSame(MaterialLot::STATUS_RELEASED, $lot->fresh()->status);
    }

    public function test_a_lot_cannot_be_created_released_without_its_certificate(): void
    {
        $this->expectException(ValidationException::class);
        MaterialLot::factory()->create(['material_id' => $this->plate->id, 'status' => MaterialLot::STATUS_RELEASED]);
    }

    public function test_the_core_release_action_is_held_to_the_rule(): void
    {
        $lot = $this->lot(['status' => MaterialLot::STATUS_QUARANTINE, 'hold_reason' => '3.1 certificate instead of 3.2']);

        $this->actingAs($this->admin)->post("/admin/material-lots/{$lot->id}/release")->assertSessionHasErrors('status');
        $this->assertSame(MaterialLot::STATUS_QUARANTINE, $lot->fresh()->status);
    }

    public function test_the_rule_does_not_touch_other_materials_or_a_disabled_module(): void
    {
        $bolts = Material::factory()->create();
        MaterialLot::factory()->create(['material_id' => $bolts->id, 'status' => MaterialLot::STATUS_RELEASED]);

        SteelSpec::factory()->create(['grade' => 'A', 'required_certificate' => null, 'material_id' => $profile = Material::factory()->create()]);
        MaterialLot::factory()->create(['material_id' => $profile->id, 'status' => MaterialLot::STATUS_RELEASED]);

        ModuleRegistry::toggle([], [ShipbuildingServiceProvider::TAB]);
        MaterialLot::factory()->create(['material_id' => $this->plate->id, 'status' => MaterialLot::STATUS_RELEASED]);

        $this->assertSame(3, MaterialLot::where('status', MaterialLot::STATUS_RELEASED)->count());
    }

    public function test_steel_spec_crud_and_validation(): void
    {
        $hp = Material::factory()->create(['code' => 'MAT-HP-200']);

        $this->actingAs($this->admin)->post('/admin/shipbuilding/steel-grades', [
            'material_id' => $hp->id, 'form' => 'profile', 'grade' => 'A', 'thickness_mm' => 10, 'profile_designation' => 'HP 200x10', 'required_certificate' => '3.1',
        ])->assertSessionHasNoErrors();

        $this->actingAs($this->admin)->post('/admin/shipbuilding/steel-grades', [
            'material_id' => $hp->id, 'form' => 'profile', 'grade' => 'A', 'required_certificate' => '4.0',
        ])->assertSessionHasErrors(['material_id', 'profile_designation', 'required_certificate']);

        $spec = SteelSpec::where('material_id', $hp->id)->firstOrFail();
        $this->actingAs($this->admin)->delete("/admin/shipbuilding/steel-grades/{$spec->id}")->assertSessionHas('success');
        $this->assertSoftDeleted('sb_steel_specs', ['id' => $spec->id]);

        $this->actingAs($this->admin)->get('/admin/shipbuilding/steel-grades')->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->component('shipbuilding/steel/Grades')->has('specs', 1));
    }

    public function test_steel_lots_list_finds_a_heat_and_says_whether_it_can_be_released(): void
    {
        $ok = $this->lot(['lot_number' => 'HEAT-AH36-7A2291']);
        $held = $this->lot(['lot_number' => 'HEAT-AH36-7A2350']);
        $this->details($ok, '7A2291', '3.2');
        $this->details($held, '7A2350', '3.1');
        MaterialLot::factory()->create(['lot_number' => 'BOLTS-1']); // not steel: not listed

        $rows = $this->actingAs($this->admin)->getJson('/admin/shipbuilding/steel-lots/rows?sort=lot_number')->assertOk();
        $rows->assertJsonPath('total', 2)
            ->assertJsonPath('data.0.release_ready', true)
            ->assertJsonPath('data.1.release_ready', false)
            ->assertJsonPath('data.1.required_certificate', '3.2');

        $this->actingAs($this->admin)->getJson('/admin/shipbuilding/steel-lots/rows?search=7a2350')
            ->assertJsonPath('total', 1)->assertJsonPath('data.0.lot_number', 'HEAT-AH36-7A2350');
    }

    public function test_editing_steel_details_and_the_certificate_scan(): void
    {
        Storage::fake();
        $lot = $this->lot();

        $this->actingAs($this->admin)->put("/admin/shipbuilding/steel-lots/{$lot->id}", [
            'heat_no' => '7A2291', 'certificate_type' => '3.2', 'certificate_no' => 'BSM-118734', 'class_stamp' => 'DNV', 'actual_thickness_mm' => 12.1,
        ])->assertSessionHasNoErrors();
        $this->assertSame('7A2291', SteelLotDetail::where('material_lot_id', $lot->id)->value('heat_no'));

        $this->actingAs($this->admin)->put("/admin/shipbuilding/steel-lots/{$lot->id}", ['certificate_type' => '9.9'])->assertSessionHasErrors('certificate_type');

        $url = "/admin/shipbuilding/steel-lots/{$lot->id}/certificate";
        $this->actingAs($this->admin)->post($url, ['file' => UploadedFile::fake()->create('cert.pdf', 50, 'application/pdf')], ['Accept' => 'application/json'])->assertOk();
        $this->actingAs($this->admin)->get($url)->assertOk()->assertDownload('cert.pdf');

        // A lot whose material is not steel has no steel details.
        $bolts = MaterialLot::factory()->create();
        $this->actingAs($this->admin)->put("/admin/shipbuilding/steel-lots/{$bolts->id}", ['heat_no' => 'X'])->assertNotFound();
    }

    public function test_importing_heat_numbers_for_received_lots(): void
    {
        $this->lot(['lot_number' => 'HEAT-AH36-7A2291']);
        MaterialLot::factory()->create(['lot_number' => 'BOLTS-1']);

        $result = app(SteelLotImporter::class)->import([
            ['lot_number' => 'HEAT-AH36-7A2291', 'heat_no' => '7A2291', 'certificate_type' => '3.2', 'certificate_no' => 'BSM-118734'],
            ['lot_number' => 'NOPE'],
            ['lot_number' => 'BOLTS-1', 'heat_no' => 'X'],
            ['lot_number' => 'HEAT-AH36-7A2291', 'certificate_type' => '4.0'],
        ], []);

        $this->assertSame(1, $result['imported']);
        $this->assertSame(['lot_number', 'lot_number', 'certificate_type'], array_column($result['errors'], 'field'));
    }

    public function test_access_and_module_gate(): void
    {
        $operator = User::factory()->create();
        $operator->assignRole('Operator');

        $this->actingAs($operator)->get('/admin/shipbuilding/steel-lots')->assertForbidden();

        ModuleRegistry::toggle([], [ShipbuildingServiceProvider::TAB]);
        $this->actingAs($this->admin)->get('/admin/shipbuilding/steel-grades')->assertNotFound();
    }
}
