<?php

use App\Shipbuilding\Http\Controllers\MilestoneController;
use App\Shipbuilding\Http\Controllers\ProjectController;
use App\Shipbuilding\Http\Controllers\QualificationTypeController;
use App\Shipbuilding\Http\Controllers\ShipbuildingHomeController;
use App\Shipbuilding\Http\Controllers\TradeController;
use App\Shipbuilding\Http\Controllers\VesselController;
use App\Shipbuilding\Http\Controllers\VesselTypeController;
use App\Shipbuilding\Http\Controllers\WorkerQualificationController;
use App\Shipbuilding\Http\Controllers\WorkforceController;
use Illuminate\Support\Facades\Route;

/*
 * Shipbuilding admin pages. Loaded by ShipbuildingServiceProvider inside
 * `web` + `auth` + `tab.access`, under the `/admin/shipbuilding` prefix and the
 * `admin.shipbuilding.` route-name prefix — so every route here is gated by the
 * `shipbuilding` tab (Settings → Access).
 */

Route::get('/', [ShipbuildingHomeController::class, 'index'])->name('index');

// Phase 0c — workforce: trades, qualification types, profiles, qualifications.
Route::resource('trades', TradeController::class)->only(['index', 'store', 'update', 'destroy']);
Route::post('trades/{trade}/toggle-active', [TradeController::class, 'toggleActive'])->name('trades.toggle-active');

Route::resource('qualification-types', QualificationTypeController::class)->only(['index', 'store', 'update', 'destroy']);
Route::post('qualification-types/{qualification_type}/toggle-active', [QualificationTypeController::class, 'toggleActive'])->name('qualification-types.toggle-active');

Route::get('workforce', [WorkforceController::class, 'index'])->name('workforce.index');
Route::get('workforce/rows', [WorkforceController::class, 'rows'])->name('workforce.rows');
Route::put('workforce/{worker}', [WorkforceController::class, 'update'])->name('workforce.update')->whereNumber('worker');

Route::get('qualifications/rows', [WorkerQualificationController::class, 'rows'])->name('qualifications.rows');
Route::resource('qualifications', WorkerQualificationController::class)->only(['index', 'store', 'update', 'destroy'])
    ->parameters(['qualifications' => 'qualification']);
Route::post('qualifications/{qualification}/certificate', [WorkerQualificationController::class, 'uploadCertificate'])->name('qualifications.certificate.store');
Route::get('qualifications/{qualification}/certificate', [WorkerQualificationController::class, 'downloadCertificate'])->name('qualifications.certificate.show');

// Phase 1a — vessels, projects and milestones.
Route::resource('vessel-types', VesselTypeController::class)->only(['index', 'store', 'update', 'destroy']);
Route::post('vessel-types/{vessel_type}/toggle-active', [VesselTypeController::class, 'toggleActive'])->name('vessel-types.toggle-active');

Route::get('vessels/rows', [VesselController::class, 'rows'])->name('vessels.rows');
Route::resource('vessels', VesselController::class)->only(['index', 'store', 'update', 'destroy']);

Route::get('projects/rows', [ProjectController::class, 'rows'])->name('projects.rows');
Route::resource('projects', ProjectController::class)->only(['index', 'show', 'store', 'update', 'destroy']);
Route::post('projects/{project}/milestones/standard', [MilestoneController::class, 'addStandard'])->name('projects.milestones.standard');
Route::resource('projects.milestones', MilestoneController::class)->only(['store', 'update', 'destroy']);
