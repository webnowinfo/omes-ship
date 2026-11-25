<?php

namespace Tests\Feature\Shipbuilding;

use App\Models\User;
use App\Shipbuilding\ShipbuildingServiceProvider;
use App\Support\ModuleRegistry;
use App\Support\TabRegistry;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Phase 0a: the shipbuilding area is one admin tab, registered by its service
 * provider, with its own routes and a landing page.
 */
class ShipbuildingAreaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        ModuleRegistry::toggle([ShipbuildingServiceProvider::TAB]);
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    public function test_the_tab_covers_every_shipbuilding_path(): void
    {
        $this->assertTrue(TabRegistry::exists(ShipbuildingServiceProvider::TAB));
        $this->assertSame('shipbuilding', TabRegistry::tabForPath('admin/shipbuilding'));
        $this->assertSame('shipbuilding', TabRegistry::tabForPath('admin/shipbuilding/projects/7'));
    }

    public function test_an_admin_opens_the_landing_page(): void
    {
        $this->actingAs($this->userWithRole('Admin'))
            ->get('/admin/shipbuilding')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('shipbuilding/Index')
                ->has('sections'));
    }

    public function test_a_supervisor_needs_the_tab_granted(): void
    {
        $supervisor = $this->userWithRole('Supervisor');

        $this->actingAs($supervisor)->get('/admin/shipbuilding')->assertForbidden();

        $supervisor->givePermissionTo(TabRegistry::permission(ShipbuildingServiceProvider::TAB));
        $this->actingAs($supervisor->fresh())->get('/admin/shipbuilding')->assertOk();
    }

    public function test_operators_and_guests_are_kept_out(): void
    {
        $this->actingAs($this->userWithRole('Operator'))->get('/admin/shipbuilding')->assertForbidden();

        auth()->logout();
        $this->get('/admin/shipbuilding')->assertRedirect(route('login'));
    }

    public function test_the_upgrade_migration_grants_the_tab_to_admin(): void
    {
        $name = TabRegistry::permission(ShipbuildingServiceProvider::TAB);
        Permission::where('name', $name)->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $migration = require database_path('migrations/shipbuilding/2026_11_25_100000_grant_shipbuilding_tab_to_admin.php');
        $migration->up();
        // Idempotent: running it twice is harmless.
        $migration->up();

        $this->assertTrue(Role::findByName('Admin')->hasPermissionTo($name));
        $this->assertFalse(Role::findByName('Supervisor')->hasPermissionTo($name));
    }
}
