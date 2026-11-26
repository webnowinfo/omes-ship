<?php

namespace Tests\Feature\Shipbuilding;

use App\Models\Material;
use App\Models\User;
use App\Shipbuilding\Importers\HullUnitImporter;
use App\Shipbuilding\Importers\PartImporter;
use App\Shipbuilding\Models\HullUnit;
use App\Shipbuilding\Models\Part;
use App\Shipbuilding\Models\Project;
use App\Shipbuilding\Models\UnitLevel;
use App\Shipbuilding\Models\WorkPackage;
use App\Shipbuilding\ShipbuildingServiceProvider;
use App\Support\ModuleRegistry;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Phase 2B-a: hull breakdown levels, hull units, parts and their imports. */
class HullTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Project $project;

    private UnitLevel $hull;

    private UnitLevel $ring;

    private UnitLevel $block;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        ModuleRegistry::toggle([ShipbuildingServiceProvider::TAB]);
        $this->admin = User::factory()->create();
        $this->admin->assignRole('Admin');
        $this->project = Project::factory()->create(['code' => 'NB-118']);
        $this->hull = UnitLevel::factory()->create(['code' => 'HULL', 'name' => 'Hull', 'depth' => 0]);
        $this->ring = UnitLevel::factory()->create(['code' => 'RING', 'name' => 'Ring section', 'depth' => 1, 'is_erection_unit' => true]);
        $this->block = UnitLevel::factory()->create(['code' => 'BLOCK', 'name' => 'Block', 'depth' => 2]);
    }

    private function createUnit(array $data, ?Project $project = null)
    {
        return $this->actingAs($this->admin)->post('/admin/shipbuilding/projects/'.($project ?? $this->project)->id.'/hull-units', [
            'level_id' => $this->block->id, 'status' => 'planned', ...$data,
        ]);
    }

    /** HULL › R3 › B210 › P210-03 */
    private function tree(): array
    {
        $hull = HullUnit::factory()->create(['project_id' => $this->project->id, 'level_id' => $this->hull->id, 'code' => 'HULL']);
        $r3 = HullUnit::factory()->under($hull)->create(['level_id' => $this->ring->id, 'code' => 'R3']);
        $b210 = HullUnit::factory()->under($r3)->create(['level_id' => $this->block->id, 'code' => 'B210', 'net_weight_t' => 1.6]);
        $panel = HullUnit::factory()->under($b210)->create(['level_id' => $this->block->id, 'code' => 'P210-03']);

        return [$hull, $r3, $b210, $panel];
    }

    public function test_unit_levels_crud_and_in_use_guard(): void
    {
        $this->actingAs($this->admin)->post('/admin/shipbuilding/unit-levels', ['code' => 'PANEL', 'name' => 'Panel', 'depth' => 3])
            ->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post('/admin/shipbuilding/unit-levels', ['code' => 'PANEL', 'name' => 'x', 'depth' => 99])
            ->assertSessionHasErrors(['code', 'depth']);

        $this->tree();
        $this->actingAs($this->admin)->delete("/admin/shipbuilding/unit-levels/{$this->ring->id}")->assertSessionHas('error');
        $this->assertNotSoftDeleted('sb_unit_levels', ['id' => $this->ring->id]);

        $this->actingAs($this->admin)->get('/admin/shipbuilding/unit-levels')->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->component('shipbuilding/unit-levels/Index')->has('levels', 4));
    }

    public function test_creating_units_sets_the_path(): void
    {
        $this->createUnit(['code' => 'HULL', 'level_id' => $this->hull->id])->assertSessionHasNoErrors();
        $hull = HullUnit::where('code', 'HULL')->firstOrFail();
        $this->createUnit(['code' => 'R3', 'level_id' => $this->ring->id, 'parent_id' => $hull->id, 'net_weight_t' => 412, 'gross_weight_t' => 448])
            ->assertSessionHasNoErrors();
        $r3 = HullUnit::where('code', 'R3')->firstOrFail();

        $this->assertSame("/{$hull->id}/", $hull->path);
        $this->assertSame("/{$hull->id}/{$r3->id}/", $r3->path);
    }

    public function test_unit_validation(): void
    {
        $this->tree();
        $other = Project::factory()->create();

        $this->createUnit(['code' => 'B210'])->assertSessionHasErrors('code');
        $this->createUnit(['code' => 'B210'], $other)->assertSessionHasNoErrors(); // codes are per project
        $this->createUnit(['code' => 'X1', 'net_weight_t' => 100, 'gross_weight_t' => 90, 'side' => 'Q', 'status' => 'floating'])
            ->assertSessionHasErrors(['gross_weight_t', 'side', 'status']);
        $this->createUnit(['code' => 'X2', 'gross_weight_t' => 90])->assertSessionHasNoErrors(); // gross alone is fine

        $foreignParent = HullUnit::where('project_id', $other->id)->first();
        $this->createUnit(['code' => 'X3', 'parent_id' => $foreignParent->id])->assertSessionHasErrors('parent_id');
    }

    public function test_moving_a_unit_rewrites_its_subtree(): void
    {
        [$hull, $r3, $b210, $panel] = $this->tree();
        $r4 = HullUnit::factory()->under($hull)->create(['level_id' => $this->ring->id, 'code' => 'R4']);

        $this->actingAs($this->admin)->put("/admin/shipbuilding/hull-units/{$b210->id}", [
            'code' => 'B210', 'level_id' => $this->block->id, 'status' => 'assembled', 'parent_id' => $r4->id,
        ])->assertSessionHasNoErrors();

        $this->assertSame("/{$hull->id}/{$r4->id}/{$b210->id}/", $b210->fresh()->path);
        $this->assertSame("/{$hull->id}/{$r4->id}/{$b210->id}/{$panel->id}/", $panel->fresh()->path);
        $this->assertSame('assembled', $b210->fresh()->status);
        $this->assertSame($r4->id, $b210->fresh()->parent_id);

        // Never under itself or its own sub-units.
        $this->actingAs($this->admin)->put("/admin/shipbuilding/hull-units/{$r4->id}", [
            'code' => 'R4', 'level_id' => $this->ring->id, 'status' => 'planned', 'parent_id' => $panel->id,
        ])->assertSessionHasErrors('parent_id');
    }

    public function test_deleting_a_unit_takes_its_subtree_and_parts(): void
    {
        [, $r3, $b210, $panel] = $this->tree();
        $part = Part::factory()->create(['hull_unit_id' => $panel->id]);

        $this->actingAs($this->admin)->delete("/admin/shipbuilding/hull-units/{$r3->id}")->assertSessionHas('success');

        foreach ([$r3, $b210, $panel] as $unit) {
            $this->assertSoftDeleted('sb_hull_units', ['id' => $unit->id]);
        }
        $this->assertSoftDeleted('sb_parts', ['id' => $part->id]);
    }

    public function test_the_explorer_loads_level_by_level_with_weights(): void
    {
        [$hull, $r3, $b210, $panel] = $this->tree();
        Part::factory()->create(['hull_unit_id' => $panel->id, 'net_weight_kg' => 500, 'quantity' => 2]);
        Part::factory()->create(['hull_unit_id' => $b210->id, 'net_weight_kg' => 250, 'quantity' => 1]);

        $this->actingAs($this->admin)->get("/admin/shipbuilding/projects/{$this->project->id}/hull")->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->component('shipbuilding/projects/Hull')
                ->has('roots', 1)->where('roots.0.code', 'HULL')->where('roots.0.child_count', 1)->where('unitCount', 4));

        $this->actingAs($this->admin)->getJson("/admin/shipbuilding/projects/{$this->project->id}/hull/children?parent={$r3->id}")
            ->assertOk()->assertJsonPath('data.0.code', 'B210')->assertJsonPath('data.0.part_count', 1);

        $detail = $this->actingAs($this->admin)->getJson("/admin/shipbuilding/hull-units/{$b210->id}")->assertOk()->json('data');
        $this->assertSame(['HULL', 'R3'], array_column($detail['breadcrumb'], 'code'));
        $this->assertSame(1.25, $detail['weights']['parts_t']);   // 2 × 500 kg + 250 kg, whole subtree
        $this->assertSame(3, $detail['weights']['part_count']);
        $this->assertSame(1.6, $detail['weights']['entered_t']);
    }

    public function test_parts_crud_and_subtree_filter(): void
    {
        [, $r3, $b210, $panel] = $this->tree();
        $elsewhere = HullUnit::factory()->create(['project_id' => $this->project->id, 'code' => 'B610']);
        $foreign = HullUnit::factory()->create();

        $url = "/admin/shipbuilding/projects/{$this->project->id}/parts";
        $this->actingAs($this->admin)->post($url, ['part_no' => '210-03-017', 'hull_unit_id' => $panel->id, 'part_type' => 'plate', 'quantity' => 1, 'status' => 'planned', 'thickness_mm' => 12])
            ->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post($url, ['part_no' => '210-03-017', 'hull_unit_id' => $foreign->id, 'part_type' => 'tube', 'quantity' => 0, 'status' => 'planned'])
            ->assertSessionHasErrors(['part_no', 'hull_unit_id', 'part_type', 'quantity']);

        Part::factory()->create(['hull_unit_id' => $b210->id, 'part_no' => '210-00-001']);
        Part::factory()->create(['hull_unit_id' => $elsewhere->id, 'part_no' => '610-00-001']);

        $this->actingAs($this->admin)->getJson("{$url}/rows?filters[unit][eq]={$r3->id}&sort=part_no")
            ->assertJsonPath('total', 2)->assertJsonPath('data.0.part_no', '210-00-001')->assertJsonPath('data.1.unit_code', 'P210-03');

        $part = Part::where('part_no', '210-03-017')->first();
        $this->actingAs($this->admin)->put("/admin/shipbuilding/parts/{$part->id}", ['part_no' => '210-03-017', 'hull_unit_id' => $panel->id, 'part_type' => 'plate', 'quantity' => 2, 'status' => 'cut'])
            ->assertSessionHasNoErrors();
        $this->assertSame('cut', $part->fresh()->status);

        $this->actingAs($this->admin)->delete("/admin/shipbuilding/parts/{$part->id}");
        $this->assertSoftDeleted('sb_parts', ['id' => $part->id]);

        $this->actingAs($this->admin)->get("{$url}?unit={$r3->id}")->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->component('shipbuilding/projects/Parts')->where('unitFilter.code', 'R3'));
    }

    public function test_hull_units_import_in_file_order_and_move_on_reimport(): void
    {
        $importer = app(HullUnitImporter::class);

        $result = $importer->import([
            ['project' => 'NB-118', 'code' => 'HULL', 'level' => 'HULL'],
            ['project' => 'NB-118', 'code' => 'B210', 'parent' => 'R3', 'level' => 'Block'],
            ['project' => 'NB-118', 'code' => 'R3', 'parent' => 'HULL', 'level' => 'RING', 'net_weight_t' => '412'],
            ['project' => 'NB-118', 'code' => 'B610', 'parent' => 'HULL', 'level' => 'MODULE'],
        ], []);

        $this->assertSame(2, $result['imported']);
        $this->assertSame(['parent', 'level'], array_column($result['errors'], 'field'));

        $again = $importer->import([
            ['project' => 'NB-118', 'code' => 'B210', 'parent' => 'R3', 'level' => 'BLOCK'],
            ['project' => 'NB-118', 'code' => 'R3', 'parent' => 'HULL', 'level' => 'RING', 'status' => 'erected'],
        ], []);
        $this->assertSame([1, 1], [$again['imported'], $again['updated']]);

        $hull = HullUnit::where('code', 'HULL')->first();
        $r3 = HullUnit::where('code', 'R3')->first();
        $this->assertSame("/{$hull->id}/{$r3->id}/", $r3->path);
        $this->assertSame('erected', $r3->status);
        $this->assertSame(412.0, (float) $r3->net_weight_t, 'An unmapped weight keeps its value.');
    }

    public function test_parts_import_needs_the_unit_and_matches_material_by_code(): void
    {
        [, , , $panel] = $this->tree();
        Material::factory()->create(['code' => 'MAT-PL-AH36-12']);

        $result = app(PartImporter::class)->import([
            ['project' => 'NB-118', 'part_no' => '210-03-017', 'unit' => 'P210-03', 'material' => 'MAT-PL-AH36-12', 'thickness_mm' => '12', 'net_weight_kg' => '1017.4'],
            ['project' => 'NB-118', 'part_no' => '210-03-018', 'unit' => 'P999'],
            ['project' => 'NB-118', 'part_no' => '210-03-019', 'unit' => 'P210-03', 'material' => 'UNOBTAINIUM'],
        ], []);

        $this->assertSame(1, $result['imported']);
        $this->assertSame(['unit', 'material'], array_column($result['errors'], 'field'));
        $this->assertSame($panel->id, Part::where('part_no', '210-03-017')->value('hull_unit_id'));
    }

    public function test_a_work_package_links_only_to_a_unit_of_its_own_project(): void
    {
        [, , $b210] = $this->tree();
        $foreign = HullUnit::factory()->create();
        $package = WorkPackage::factory()->create(['project_id' => $this->project->id]);
        $payload = fn (int $unitId) => [
            'order_no' => $package->workOrder->order_no, 'line_id' => $package->workOrder->line_id, 'hull_unit_id' => $unitId,
            'stage' => 'block_assembly', 'discipline' => 'hull', 'planned_start_at' => '2026-02-02', 'planned_end_at' => '2026-02-20',
            'budget_hours' => 100, 'progress_method' => 'manual',
        ];

        $this->actingAs($this->admin)->put("/admin/shipbuilding/work-packages/{$package->id}", $payload($foreign->id))->assertSessionHasErrors('hull_unit_id');
        $this->actingAs($this->admin)->put("/admin/shipbuilding/work-packages/{$package->id}", $payload($b210->id))->assertSessionHasNoErrors();
        $this->assertSame($b210->id, $package->fresh()->hull_unit_id);
    }

    public function test_access_and_module_gate(): void
    {
        $operator = User::factory()->create();
        $operator->assignRole('Operator');

        $this->actingAs($operator)->get("/admin/shipbuilding/projects/{$this->project->id}/hull")->assertForbidden();
        $this->actingAs($operator)->getJson("/admin/shipbuilding/projects/{$this->project->id}/parts/rows")->assertForbidden();

        ModuleRegistry::toggle([], [ShipbuildingServiceProvider::TAB]);
        $this->actingAs($this->admin)->get('/admin/shipbuilding/unit-levels')->assertNotFound();
    }
}
