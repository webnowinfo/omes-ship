<?php

use App\Shipbuilding\ShipbuildingServiceProvider;
use App\Support\TabRegistry;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Create the `tab:shipbuilding` permission and grant it to Admin on upgrade.
 *
 * Fresh installs get it from RolesAndPermissionsSeeder, which reads every tab
 * including the one ShipbuildingServiceProvider registers; this covers
 * databases installed before the shipbuilding area existed. Supervisors get it
 * like any other admin tab: granted in Settings → Access.
 */
return new class extends Migration
{
    public function up(): void
    {
        // The roles/permissions tables only exist once the app is installed.
        if (! Schema::hasTable('permissions')) {
            return;
        }

        $name = TabRegistry::permission(ShipbuildingServiceProvider::TAB);
        Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);

        Role::where('name', 'Admin')->where('guard_name', 'web')->first()?->givePermissionTo($name);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        Permission::where('name', TabRegistry::permission(ShipbuildingServiceProvider::TAB))->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
