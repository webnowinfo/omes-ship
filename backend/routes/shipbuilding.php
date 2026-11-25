<?php

use App\Shipbuilding\Http\Controllers\ShipbuildingHomeController;
use Illuminate\Support\Facades\Route;

/*
 * Shipbuilding admin pages. Loaded by ShipbuildingServiceProvider inside
 * `web` + `auth` + `tab.access`, under the `/admin/shipbuilding` prefix and the
 * `admin.shipbuilding.` route-name prefix — so every route here is gated by the
 * `shipbuilding` tab (Settings → Access).
 */

Route::get('/', [ShipbuildingHomeController::class, 'index'])->name('index');
