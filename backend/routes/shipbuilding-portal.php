<?php

use App\Shipbuilding\Http\Controllers\PortalController;
use Illuminate\Support\Facades\Route;

/*
 * The shipbuilding portal for class surveyors and owner representatives
 * (docs/shipbuilding §5.2, decision 9). Loaded by ShipbuildingServiceProvider
 * inside `web` + `auth` + PortalAccess, under `/shipbuilding-portal` and the
 * `shipbuilding.portal.` route-name prefix.
 */

Route::get('/', [PortalController::class, 'index'])->name('index');
Route::get('projects/{project}', [PortalController::class, 'project'])->name('projects.show');
Route::post('projects/{project}/inspections/{inspection_request}/sign', [PortalController::class, 'sign'])->name('inspections.sign');
Route::get('projects/{project}/drawings/{drawing}', [PortalController::class, 'drawing'])->name('drawings.show');
Route::post('projects/{project}/punch', [PortalController::class, 'raisePunch'])->name('punch.store');
Route::post('projects/{project}/punch/{punch_item}/step', [PortalController::class, 'punchStep'])->name('punch.step');
Route::post('projects/{project}/completions/{system_completion}/sign', [PortalController::class, 'signCompletion'])->name('completions.sign');
