<?php

namespace Tests\Feature\Shipbuilding;

use App\Import\ImportRegistry;
use App\Models\Customer;
use App\Shipbuilding\Importers\MilestoneImporter;
use App\Shipbuilding\Importers\ProjectImporter;
use App\Shipbuilding\Importers\VesselImporter;
use App\Shipbuilding\Models\Milestone;
use App\Shipbuilding\Models\Project;
use App\Shipbuilding\Models\Vessel;
use App\Shipbuilding\Models\VesselType;
use App\Shipbuilding\ShipbuildingServiceProvider;
use App\Support\ModuleRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Phase 1a imports: vessels, projects and milestones through Admin → Import. */
class ProjectImportersTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_importers_are_offered_only_while_the_module_is_on(): void
    {
        $keys = fn () => array_map(fn ($i) => $i->key(), array_values(app(ImportRegistry::class)->all()));

        $this->assertNotContains('sb_vessels', $keys());

        ModuleRegistry::toggle([ShipbuildingServiceProvider::TAB]);
        $this->assertContains('sb_vessels', $keys());
        $this->assertContains('sb_projects', $keys());
        $this->assertContains('sb_milestones', $keys());
    }

    public function test_vessels_import_inserts_updates_and_reports_bad_rows(): void
    {
        VesselType::factory()->create(['code' => 'GEN_CARGO', 'name' => 'General cargo']);
        $importer = app(VesselImporter::class);

        $result = $importer->import([
            ['hull_no' => 'NB-118', 'name' => 'Nordic Trader', 'imo_no' => '9074729', 'vessel_type' => 'GEN_CARGO', 'flag' => 'mt', 'loa_m' => '89.95'],
            ['hull_no' => 'NB-119', 'vessel_type' => 'General cargo'],
            ['hull_no' => 'NB-120', 'vessel_type' => 'SUBMARINE'],
            ['name' => 'No identity', 'vessel_type' => 'GEN_CARGO'],
            // 1234567 would pass: 1·7+2·6+3·5+4·4+5·3+6·2 = 77, check digit 7.
            ['hull_no' => 'NB-121', 'imo_no' => '1234568', 'vessel_type' => 'GEN_CARGO'],
        ], ['strategy' => 'update_or_create']);

        $this->assertSame(2, $result['imported']);
        $this->assertSame(['vessel_type', 'hull_no', 'imo_no'], array_column($result['errors'], 'field'));
        $this->assertSame([3, 4, 5], array_column($result['errors'], 'row'));
        $this->assertSame('MT', Vessel::where('hull_no', 'NB-118')->value('flag'));

        // Same hull number again: updated, and unmapped fields keep their values.
        $again = $importer->import([['hull_no' => 'NB-118', 'name' => 'Nordic Trader II', 'vessel_type' => 'GEN_CARGO']], []);
        $this->assertSame(1, $again['updated']);
        $vessel = Vessel::where('hull_no', 'NB-118')->first();
        $this->assertSame('Nordic Trader II', $vessel->name);
        $this->assertSame('9074729', $vessel->imo_no);
    }

    public function test_projects_import_resolves_vessel_and_customer(): void
    {
        $vessel = Vessel::factory()->create(['hull_no' => 'NB-118', 'imo_no' => '9074729']);
        $customer = Customer::factory()->create(['code' => 'CUST-NORDCARGO']);

        $result = app(ProjectImporter::class)->import([
            ['code' => 'NB-118', 'name' => 'Coastal cargo ship', 'vessel' => '9074729', 'customer' => 'CUST-NORDCARGO',
                'planned_start_date' => '2026-01-05', 'planned_end_date' => '2027-03-31', 'currency' => 'eur', 'contract_value' => '24500000'],
            ['code' => 'NB-999', 'name' => 'Ghost', 'vessel' => 'NB-999', 'planned_start_date' => '2026-01-01', 'planned_end_date' => '2026-12-31'],
            ['code' => 'NB-777', 'name' => 'Backwards', 'vessel' => 'NB-118', 'planned_start_date' => '2027-01-01', 'planned_end_date' => '2026-01-01'],
        ], []);

        $this->assertSame(1, $result['imported']);
        $this->assertSame(['vessel', 'planned_end_date'], array_column($result['errors'], 'field'));

        $project = Project::where('code', 'NB-118')->firstOrFail();
        $this->assertSame($vessel->id, $project->vessel_id);
        $this->assertSame($customer->id, $project->customer_id);
        $this->assertSame('EUR', $project->currency);
        $this->assertSame('newbuild', $project->type);
        $this->assertSame('planning', $project->status);
    }

    public function test_milestones_import_matches_by_type_or_name_and_caps_payments(): void
    {
        $project = Project::factory()->create(['code' => 'NB-118']);
        $importer = app(MilestoneImporter::class);

        $first = $importer->import([
            ['project' => 'NB-118', 'type' => 'steel_cutting', 'planned_date' => '2026-02-02', 'payment_pct' => '20'],
            ['project' => 'NB-118', 'type' => 'custom', 'name' => 'Main engine on board', 'planned_date' => '2026-12-15'],
            ['project' => 'NB-118', 'type' => 'launching', 'payment_pct' => '90'],
            ['project' => 'NB-404', 'type' => 'delivery'],
            ['project' => 'NB-118', 'type' => 'custom'],
        ], []);

        $this->assertSame(2, $first['imported']);
        $this->assertSame(['payment_pct', 'project', 'name'], array_column($first['errors'], 'field'));
        $this->assertSame('Steel cutting', $project->milestones()->where('type', 'steel_cutting')->value('name'));

        $second = $importer->import([
            ['project' => 'NB-118', 'type' => 'steel_cutting', 'actual_date' => '2026-02-04', 'payment_pct' => '20'],
            ['project' => 'NB-118', 'type' => 'custom', 'name' => 'Main engine on board', 'forecast_date' => '2026-12-20'],
        ], ['strategy' => 'update_or_create']);

        $this->assertSame(2, $second['updated']);
        $this->assertSame(2, Milestone::count());
        $this->assertSame(2, $project->milestones()->where('type', 'steel_cutting')->first()->slipDays());
    }

    public function test_skip_existing_and_error_on_duplicate(): void
    {
        VesselType::factory()->create(['code' => 'TUG']);
        Vessel::factory()->create(['hull_no' => 'NB-121']);
        $row = [['hull_no' => 'NB-121', 'name' => 'Changed', 'vessel_type' => 'TUG']];

        $this->assertSame(1, app(VesselImporter::class)->import($row, ['strategy' => 'skip_existing'])['skipped']);
        $this->assertCount(1, app(VesselImporter::class)->import($row, ['strategy' => 'error_on_duplicate'])['errors']);
        $this->assertNotSame('Changed', Vessel::where('hull_no', 'NB-121')->value('name'));
    }
}
