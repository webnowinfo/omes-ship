<?php

namespace Tests\Feature\Shipbuilding;

use App\Models\User;
use App\Shipbuilding\ShipbuildingServiceProvider;
use App\Support\DemoDatasetRegistry;
use App\Support\ModuleRegistry;
use App\Support\TabRegistry;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Shipbuilding is an optional module that is off by default: only a shipyard
 * sees it. Installing the Commercial shipyard example company switches it on;
 * installing another example company switches it off again.
 */
class ShipbuildingModuleTest extends TestCase
{
    use RefreshDatabase;

    private const MODULE = ShipbuildingServiceProvider::TAB;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->admin = User::factory()->create();
        $this->admin->assignRole('Admin');
    }

    private function savedSelection(): ?array
    {
        $value = DB::table('system_settings')->where('key', ModuleRegistry::SETTING_KEY)->value('value');

        return $value === null ? null : json_decode($value, true);
    }

    public function test_it_is_off_by_default_and_the_area_is_gone(): void
    {
        $this->assertNull($this->savedSelection());
        $this->assertFalse(ModuleRegistry::isModuleEnabled(self::MODULE));
        // Every other module still follows the "all on" default.
        $this->assertTrue(ModuleRegistry::isModuleEnabled('hr'));

        $this->assertNotContains(self::MODULE, TabRegistry::accessibleFor($this->admin));
        $this->actingAs($this->admin)->get('/admin/shipbuilding')->assertNotFound();
        $this->actingAs($this->admin)->get('/admin/shipbuilding/workforce')->assertNotFound();

        $form = collect(ModuleRegistry::forForm())->firstWhere('key', self::MODULE);
        $this->assertSame('Shipbuilding', $form['label']);
        $this->assertFalse($form['enabled']);
    }

    public function test_switching_it_on_opens_the_area(): void
    {
        ModuleRegistry::toggle([self::MODULE]);

        $this->assertContains(self::MODULE, TabRegistry::accessibleFor($this->admin));
        $this->actingAs($this->admin)->get('/admin/shipbuilding')->assertOk();
        $this->assertTrue(ModuleRegistry::isModuleEnabled('hr'), 'Switching one module on must not switch others off.');
    }

    public function test_the_shipyard_example_switches_it_on_and_another_example_off(): void
    {
        DemoDatasetRegistry::syncModules('shipyard');
        $this->assertTrue(ModuleRegistry::isModuleEnabled(self::MODULE));

        DemoDatasetRegistry::syncModules('bakery');
        $this->assertFalse(ModuleRegistry::isModuleEnabled(self::MODULE));
    }

    public function test_examples_leave_modules_they_do_not_name_alone(): void
    {
        ModuleRegistry::save(['materials', 'reports']); // the admin switched HR and others off

        DemoDatasetRegistry::syncModules('shipyard');

        $this->assertEqualsCanonicalizing(['materials', 'reports', self::MODULE], ModuleRegistry::enabled());
    }

    public function test_an_unchanged_selection_is_not_written(): void
    {
        DemoDatasetRegistry::syncModules('bakery'); // already off: nothing to do

        $this->assertNull($this->savedSelection(), 'The install should keep following the defaults.');
    }

    public function test_the_upgrade_switches_it_on_only_where_the_shipyard_was_loaded(): void
    {
        $migration = require database_path('migrations/shipbuilding/2026_11_25_120000_enable_shipbuilding_module_for_shipyard_installs.php');

        DB::table('system_settings')->updateOrInsert(['key' => 'sample_data_loaded'], ['value' => json_encode('bakery')]);
        $migration->up();
        $this->assertFalse(ModuleRegistry::isModuleEnabled(self::MODULE));

        DB::table('system_settings')->updateOrInsert(['key' => 'sample_data_loaded'], ['value' => json_encode('shipyard')]);
        $migration->up();
        $this->assertTrue(ModuleRegistry::isModuleEnabled(self::MODULE));
    }
}
