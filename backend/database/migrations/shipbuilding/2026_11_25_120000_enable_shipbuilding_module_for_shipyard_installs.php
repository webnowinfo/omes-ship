<?php

use App\Shipbuilding\ShipbuildingServiceProvider;
use App\Support\ModuleRegistry;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Shipbuilding became an optional module that is off by default. An
 * installation that already loaded the Commercial shipyard example company
 * keeps the area it was using: the module is switched on there. Every other
 * installation is left alone, which means off.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('system_settings')) {
            return;
        }

        $loaded = json_decode((string) DB::table('system_settings')->where('key', 'sample_data_loaded')->value('value'), true);

        if ($loaded === 'shipyard') {
            ModuleRegistry::toggle([ShipbuildingServiceProvider::TAB]);
        }
    }

    public function down(): void
    {
        // Nothing to undo: the module setting is the admin's from here on.
    }
};
