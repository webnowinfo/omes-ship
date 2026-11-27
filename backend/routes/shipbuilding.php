<?php

use App\Shipbuilding\Http\Controllers\CableController;
use App\Shipbuilding\Http\Controllers\CommissioningBoardController;
use App\Shipbuilding\Http\Controllers\CuttingStationController;
use App\Shipbuilding\Http\Controllers\DimensionalController;
use App\Shipbuilding\Http\Controllers\DossierController;
use App\Shipbuilding\Http\Controllers\DrawingController;
use App\Shipbuilding\Http\Controllers\EquipmentController;
use App\Shipbuilding\Http\Controllers\ErectionController;
use App\Shipbuilding\Http\Controllers\FacilityController;
use App\Shipbuilding\Http\Controllers\FacilityPlannerController;
use App\Shipbuilding\Http\Controllers\FormingController;
use App\Shipbuilding\Http\Controllers\HullController;
use App\Shipbuilding\Http\Controllers\InspectionController;
use App\Shipbuilding\Http\Controllers\ItpController;
use App\Shipbuilding\Http\Controllers\MilestoneController;
use App\Shipbuilding\Http\Controllers\NdtController;
use App\Shipbuilding\Http\Controllers\NestController;
use App\Shipbuilding\Http\Controllers\OutfittingProgressController;
use App\Shipbuilding\Http\Controllers\OutfittingTreeController;
use App\Shipbuilding\Http\Controllers\PartController;
use App\Shipbuilding\Http\Controllers\PipeSpoolController;
use App\Shipbuilding\Http\Controllers\ProductionController;
use App\Shipbuilding\Http\Controllers\ProjectController;
use App\Shipbuilding\Http\Controllers\PunchController;
use App\Shipbuilding\Http\Controllers\QualificationTypeController;
use App\Shipbuilding\Http\Controllers\RemnantController;
use App\Shipbuilding\Http\Controllers\ShipbuildingHomeController;
use App\Shipbuilding\Http\Controllers\SpoolStationController;
use App\Shipbuilding\Http\Controllers\SteelController;
use App\Shipbuilding\Http\Controllers\SystemTestController;
use App\Shipbuilding\Http\Controllers\TestProcedureController;
use App\Shipbuilding\Http\Controllers\TraceabilityController;
use App\Shipbuilding\Http\Controllers\TradeController;
use App\Shipbuilding\Http\Controllers\TradeHoursController;
use App\Shipbuilding\Http\Controllers\TrialController;
use App\Shipbuilding\Http\Controllers\UnitLevelController;
use App\Shipbuilding\Http\Controllers\VesselController;
use App\Shipbuilding\Http\Controllers\VesselTypeController;
use App\Shipbuilding\Http\Controllers\WeldController;
use App\Shipbuilding\Http\Controllers\WelderController;
use App\Shipbuilding\Http\Controllers\WeldingProcedureController;
use App\Shipbuilding\Http\Controllers\WeldStationController;
use App\Shipbuilding\Http\Controllers\WorkerQualificationController;
use App\Shipbuilding\Http\Controllers\WorkforceController;
use App\Shipbuilding\Http\Controllers\WorkPackageController;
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

// Phase 1b — work packages, dependencies, critical path and Gantt.
Route::get('projects/{project}/work-packages', [WorkPackageController::class, 'index'])->name('projects.work-packages.index');
Route::get('projects/{project}/work-packages/rows', [WorkPackageController::class, 'rows'])->name('projects.work-packages.rows');
Route::post('projects/{project}/work-packages', [WorkPackageController::class, 'store'])->name('projects.work-packages.store');
Route::get('projects/{project}/gantt', [WorkPackageController::class, 'gantt'])->name('projects.gantt');
Route::get('work-packages/{work_package}', [WorkPackageController::class, 'show'])->name('work-packages.show');
Route::put('work-packages/{work_package}', [WorkPackageController::class, 'update'])->name('work-packages.update');
Route::delete('work-packages/{work_package}', [WorkPackageController::class, 'destroy'])->name('work-packages.destroy');
Route::post('work-packages/{work_package}/dependencies', [WorkPackageController::class, 'link'])->name('work-packages.dependencies.store');
Route::delete('work-packages/{work_package}/dependencies/{dependency}', [WorkPackageController::class, 'unlink'])->name('work-packages.dependencies.destroy');

// Phase 1c — facilities, bookings and the facility planner.
Route::resource('facilities', FacilityController::class)->only(['index', 'store', 'update', 'destroy']);
Route::post('facilities/{facility}/toggle-active', [FacilityController::class, 'toggleActive'])->name('facilities.toggle-active');
Route::get('facility-planner', [FacilityPlannerController::class, 'index'])->name('facility-planner.index');
Route::post('facility-reservations', [FacilityPlannerController::class, 'store'])->name('facility-reservations.store');
Route::put('facility-reservations/{reservation}', [FacilityPlannerController::class, 'update'])->name('facility-reservations.update');
Route::delete('facility-reservations/{reservation}', [FacilityPlannerController::class, 'destroy'])->name('facility-reservations.destroy');

// Phase 1d — progress, snapshots, hours by trade and trade loading.
Route::post('projects/{project}/progress-snapshot', [ProjectController::class, 'snapshot'])->name('projects.progress-snapshot');
Route::post('work-packages/{work_package}/trade-hours', [TradeHoursController::class, 'store'])->name('work-packages.trade-hours.store');
Route::put('work-packages/{work_package}/trade-hours/{trade_hours}', [TradeHoursController::class, 'update'])->name('work-packages.trade-hours.update');
Route::delete('work-packages/{work_package}/trade-hours/{trade_hours}', [TradeHoursController::class, 'destroy'])->name('work-packages.trade-hours.destroy');
Route::get('resource-loading', [TradeHoursController::class, 'loading'])->name('resource-loading.index');

// Phase 2B-a — hull breakdown: levels, units, parts.
Route::resource('unit-levels', UnitLevelController::class)->only(['index', 'store', 'update', 'destroy']);
Route::get('projects/{project}/hull', [HullController::class, 'index'])->name('projects.hull.index');
Route::get('projects/{project}/hull/children', [HullController::class, 'children'])->name('projects.hull.children');
Route::post('projects/{project}/hull-units', [HullController::class, 'store'])->name('projects.hull-units.store');
Route::get('hull-units/{hull_unit}', [HullController::class, 'show'])->name('hull-units.show');
Route::put('hull-units/{hull_unit}', [HullController::class, 'update'])->name('hull-units.update');
Route::delete('hull-units/{hull_unit}', [HullController::class, 'destroy'])->name('hull-units.destroy');
Route::get('projects/{project}/parts', [PartController::class, 'index'])->name('projects.parts.index');
Route::get('projects/{project}/parts/rows', [PartController::class, 'rows'])->name('projects.parts.rows');
Route::post('projects/{project}/parts', [PartController::class, 'store'])->name('projects.parts.store');
Route::put('parts/{part}', [PartController::class, 'update'])->name('parts.update');
Route::delete('parts/{part}', [PartController::class, 'destroy'])->name('parts.destroy');

// Phase 2B-b — steel grades and steel lots (heat number, mill certificate).
Route::get('steel-grades', [SteelController::class, 'grades'])->name('steel-grades.index');
Route::post('steel-grades', [SteelController::class, 'storeSpec'])->name('steel-grades.store');
Route::put('steel-grades/{steel_spec}', [SteelController::class, 'updateSpec'])->name('steel-grades.update');
Route::delete('steel-grades/{steel_spec}', [SteelController::class, 'destroySpec'])->name('steel-grades.destroy');
Route::get('steel-lots', [SteelController::class, 'lots'])->name('steel-lots.index');
Route::get('steel-lots/rows', [SteelController::class, 'lotRows'])->name('steel-lots.rows');
Route::put('steel-lots/{material_lot}', [SteelController::class, 'updateLot'])->name('steel-lots.update')->whereNumber('material_lot');
Route::post('steel-lots/{material_lot}/certificate', [SteelController::class, 'uploadCertificate'])->name('steel-lots.certificate.store');
Route::get('steel-lots/{material_lot}/certificate', [SteelController::class, 'downloadCertificate'])->name('steel-lots.certificate.show');

// Phase 2B-c — nests, the cutting station, remnants and forming.
Route::get('projects/{project}/nests', [NestController::class, 'index'])->name('projects.nests.index');
Route::get('projects/{project}/nests/rows', [NestController::class, 'rows'])->name('projects.nests.rows');
Route::post('projects/{project}/nests', [NestController::class, 'store'])->name('projects.nests.store');
Route::get('nests/{nest}', [NestController::class, 'show'])->name('nests.show');
Route::put('nests/{nest}', [NestController::class, 'update'])->name('nests.update');
Route::delete('nests/{nest}', [NestController::class, 'destroy'])->name('nests.destroy');
Route::post('nests/{nest}/release', [NestController::class, 'release'])->name('nests.release');
Route::post('nests/{nest}/reopen', [NestController::class, 'reopen'])->name('nests.reopen');
Route::post('nests/{nest}/cancel', [NestController::class, 'cancel'])->name('nests.cancel');
Route::get('nests/{nest}/candidates', [NestController::class, 'candidates'])->name('nests.candidates');
Route::post('nests/{nest}/parts', [NestController::class, 'storePart'])->name('nests.parts.store');
Route::delete('nests/{nest}/parts/{nest_part}', [NestController::class, 'destroyPart'])->name('nests.parts.destroy');
Route::post('nests/{nest}/remnants', [RemnantController::class, 'store'])->name('nests.remnants.store');

Route::get('cutting-station', [CuttingStationController::class, 'index'])->name('cutting-station.index');
Route::get('cutting-station/lookup', [CuttingStationController::class, 'lookup'])->name('cutting-station.lookup');
Route::post('cutting-station/nests/{nest}/check', [CuttingStationController::class, 'check'])->name('cutting-station.check');
Route::post('cutting-station/nests/{nest}/cut', [CuttingStationController::class, 'cut'])->name('cutting-station.cut');

Route::get('remnants', [RemnantController::class, 'index'])->name('remnants.index');
Route::get('remnants/rows', [RemnantController::class, 'rows'])->name('remnants.rows');
Route::get('remnants/labels', [RemnantController::class, 'labels'])->name('remnants.labels');
Route::put('remnants/{remnant}', [RemnantController::class, 'update'])->name('remnants.update');
Route::post('remnants/{remnant}/scrap', [RemnantController::class, 'scrap'])->name('remnants.scrap');
Route::delete('remnants/{remnant}', [RemnantController::class, 'destroy'])->name('remnants.destroy');

Route::get('forming', [FormingController::class, 'index'])->name('forming.index');
Route::get('forming/rows', [FormingController::class, 'rows'])->name('forming.rows');
Route::post('parts/{part}/formed', [FormingController::class, 'markFormed'])->name('parts.formed');

// Phase 2B-d — steel traceability, erection sequence, drawing register, production figures.
Route::get('traceability', [TraceabilityController::class, 'index'])->name('traceability.index');
Route::get('hull-units/{hull_unit}/certificates', [TraceabilityController::class, 'certificates'])->name('hull-units.certificates');

Route::get('projects/{project}/erection', [ErectionController::class, 'index'])->name('projects.erection.index');
Route::put('erection-plan/{hull_unit}', [ErectionController::class, 'update'])->name('erection-plan.update');
Route::post('hull-units/{hull_unit}/erection/move', [ErectionController::class, 'move'])->name('hull-units.erection.move');
Route::post('hull-units/{hull_unit}/erect', [ErectionController::class, 'erect'])->name('hull-units.erect');

Route::get('projects/{project}/drawings', [DrawingController::class, 'index'])->name('projects.drawings.index');
Route::get('projects/{project}/drawings/rows', [DrawingController::class, 'rows'])->name('projects.drawings.rows');
Route::post('projects/{project}/drawings', [DrawingController::class, 'store'])->name('projects.drawings.store');
Route::put('drawings/{drawing}', [DrawingController::class, 'update'])->name('drawings.update');
Route::delete('drawings/{drawing}', [DrawingController::class, 'destroy'])->name('drawings.destroy');
Route::post('drawings/{drawing}/release', [DrawingController::class, 'release'])->name('drawings.release');
Route::post('drawings/{drawing}/file', [DrawingController::class, 'uploadFile'])->name('drawings.file.store');
Route::get('drawings/{drawing}/file', [DrawingController::class, 'downloadFile'])->name('drawings.file.show');
Route::post('parts/{part}/confirm-revision', [DrawingController::class, 'confirmPart'])->name('parts.confirm-revision');

Route::get('projects/{project}/production', [ProductionController::class, 'index'])->name('projects.production.index');

// Phase 3a — welding procedures (WPS, PQR), welder scopes and continuity.
Route::get('wps', [WeldingProcedureController::class, 'wps'])->name('wps.index');
Route::post('wps', [WeldingProcedureController::class, 'storeWps'])->name('wps.store');
Route::put('wps/{wps}', [WeldingProcedureController::class, 'updateWps'])->name('wps.update');
Route::delete('wps/{wps}', [WeldingProcedureController::class, 'destroyWps'])->name('wps.destroy');
Route::post('wps/{wps}/approve', [WeldingProcedureController::class, 'approveWps'])->name('wps.approve');
Route::post('wps/{wps}/withdraw', [WeldingProcedureController::class, 'withdrawWps'])->name('wps.withdraw');
Route::post('wps/{wps}/revisions', [WeldingProcedureController::class, 'reviseWps'])->name('wps.revisions.store');
Route::get('pqrs', [WeldingProcedureController::class, 'pqrs'])->name('pqrs.index');
Route::post('pqrs', [WeldingProcedureController::class, 'storePqr'])->name('pqrs.store');
Route::put('pqrs/{pqr}', [WeldingProcedureController::class, 'updatePqr'])->name('pqrs.update');
Route::delete('pqrs/{pqr}', [WeldingProcedureController::class, 'destroyPqr'])->name('pqrs.destroy');
Route::post('pqrs/{pqr}/report', [WeldingProcedureController::class, 'uploadReport'])->name('pqrs.report.store');
Route::get('pqrs/{pqr}/report', [WeldingProcedureController::class, 'downloadReport'])->name('pqrs.report.show');
Route::get('welders', [WelderController::class, 'index'])->name('welders.index');
Route::put('welders/{qualification}', [WelderController::class, 'updateScope'])->name('welders.scope.update');
Route::post('welders/{qualification}/continuity', [WelderController::class, 'confirmContinuity'])->name('welders.continuity.store');

// Phase 3b — weld map, weld records with the qualification check, weld station.
Route::get('projects/{project}/welds', [WeldController::class, 'index'])->name('projects.welds.index');
Route::get('projects/{project}/welds/rows', [WeldController::class, 'rows'])->name('projects.welds.rows');
Route::post('projects/{project}/welds', [WeldController::class, 'store'])->name('projects.welds.store');
Route::get('hull-units/{hull_unit}/welds', [WeldController::class, 'forUnit'])->name('hull-units.welds');
Route::put('weld-joints/{weld_joint}', [WeldController::class, 'update'])->name('weld-joints.update');
Route::delete('weld-joints/{weld_joint}', [WeldController::class, 'destroy'])->name('weld-joints.destroy');
Route::post('weld-joints/{weld_joint}/fitted', [WeldController::class, 'fitted'])->name('weld-joints.fitted');
Route::post('weld-joints/{weld_joint}/vt-accept', [WeldController::class, 'acceptVisual'])->name('weld-joints.vt-accept');
Route::post('weld-joints/{weld_joint}/vt-reject', [WeldController::class, 'rejectVisual'])->name('weld-joints.vt-reject');
Route::get('weld-joints/{weld_joint}/records', [WeldController::class, 'records'])->name('weld-joints.records.index');
Route::post('weld-joints/{weld_joint}/records', [WeldController::class, 'storeRecord'])->name('weld-joints.records.store');
Route::delete('weld-records/{weld_record}', [WeldController::class, 'destroyRecord'])->name('weld-records.destroy');
Route::get('weld-station', [WeldStationController::class, 'index'])->name('weld-station.index');
Route::get('weld-station/joint', [WeldStationController::class, 'joint'])->name('weld-station.joint');
Route::get('weld-station/worker', [WeldStationController::class, 'worker'])->name('weld-station.worker');
Route::post('weld-station/joints/{weld_joint}/options', [WeldStationController::class, 'options'])->name('weld-station.options');

// Phase 3c — NDT requests and results, dimensional control.
Route::get('projects/{project}/ndt', [NdtController::class, 'index'])->name('projects.ndt.index');
Route::post('projects/{project}/ndt', [NdtController::class, 'store'])->name('projects.ndt.store');
Route::put('projects/{project}/ndt-settings', [NdtController::class, 'settings'])->name('projects.ndt.settings');
Route::get('ndt-requests/{ndt_request}', [NdtController::class, 'show'])->name('ndt-requests.show');
Route::delete('ndt-requests/{ndt_request}', [NdtController::class, 'destroy'])->name('ndt-requests.destroy');
Route::post('ndt-requests/{ndt_request}/results', [NdtController::class, 'storeResult'])->name('ndt-requests.results.store');
Route::get('hull-units/{hull_unit}/dimensional', [DimensionalController::class, 'index'])->name('hull-units.dimensional.index');
Route::post('hull-units/{hull_unit}/dimensional', [DimensionalController::class, 'store'])->name('hull-units.dimensional.store');
Route::delete('dimensional-checks/{dimensional_check}', [DimensionalController::class, 'destroy'])->name('dimensional-checks.destroy');
Route::post('dimensional-checks/{dimensional_check}/points', [DimensionalController::class, 'storePoint'])->name('dimensional-checks.points.store');
Route::post('dimensional-checks/{dimensional_check}/import', [DimensionalController::class, 'import'])->name('dimensional-checks.import');
Route::post('dimensional-checks/{dimensional_check}/complete', [DimensionalController::class, 'complete'])->name('dimensional-checks.complete');
Route::delete('dimensional-points/{dimensional_point}', [DimensionalController::class, 'destroyPoint'])->name('dimensional-points.destroy');

// Phase 3d — ITP templates, inspection requests, hold points, external parties.
Route::get('itp-templates', [ItpController::class, 'index'])->name('itp-templates.index');
Route::post('itp-templates', [ItpController::class, 'store'])->name('itp-templates.store');
Route::get('itp-templates/{itp_template}', [ItpController::class, 'show'])->name('itp-templates.show');
Route::put('itp-templates/{itp_template}', [ItpController::class, 'update'])->name('itp-templates.update');
Route::delete('itp-templates/{itp_template}', [ItpController::class, 'destroy'])->name('itp-templates.destroy');
Route::post('itp-templates/{itp_template}/items', [ItpController::class, 'storeItem'])->name('itp-templates.items.store');
Route::put('itp-items/{itp_item}', [ItpController::class, 'updateItem'])->name('itp-items.update');
Route::delete('itp-items/{itp_item}', [ItpController::class, 'destroyItem'])->name('itp-items.destroy');
Route::get('projects/{project}/inspections', [InspectionController::class, 'index'])->name('projects.inspections.index');
Route::post('projects/{project}/inspections', [InspectionController::class, 'store'])->name('projects.inspections.store');
Route::post('inspections/{inspection_request}/confirm', [InspectionController::class, 'confirm'])->name('inspections.confirm');
Route::post('inspections/{inspection_request}/postpone', [InspectionController::class, 'postpone'])->name('inspections.postpone');
Route::post('inspections/{inspection_request}/cancel', [InspectionController::class, 'cancel'])->name('inspections.cancel');
Route::post('inspections/{inspection_request}/sign', [InspectionController::class, 'sign'])->name('inspections.sign');
Route::post('projects/{project}/members', [InspectionController::class, 'storeMember'])->name('projects.members.store');
Route::delete('project-members/{project_member}', [InspectionController::class, 'destroyMember'])->name('project-members.destroy');

// Phase 4a — zones, systems, equipment with preservation.
Route::get('projects/{project}/zones', [OutfittingTreeController::class, 'zones'])->name('projects.zones.index');
Route::post('projects/{project}/zones', [OutfittingTreeController::class, 'storeZone'])->name('projects.zones.store');
Route::put('zones/{zone}', [OutfittingTreeController::class, 'updateZone'])->name('zones.update');
Route::delete('zones/{zone}', [OutfittingTreeController::class, 'destroyZone'])->name('zones.destroy');
Route::get('projects/{project}/systems', [OutfittingTreeController::class, 'systems'])->name('projects.systems.index');
Route::post('projects/{project}/systems', [OutfittingTreeController::class, 'storeSystem'])->name('projects.systems.store');
Route::get('systems/{system}', [OutfittingTreeController::class, 'showSystem'])->name('systems.show');
Route::put('systems/{system}', [OutfittingTreeController::class, 'updateSystem'])->name('systems.update');
Route::delete('systems/{system}', [OutfittingTreeController::class, 'destroySystem'])->name('systems.destroy');
Route::get('projects/{project}/equipment', [EquipmentController::class, 'index'])->name('projects.equipment.index');
Route::get('projects/{project}/equipment/rows', [EquipmentController::class, 'rows'])->name('projects.equipment.rows');
Route::post('projects/{project}/equipment', [EquipmentController::class, 'store'])->name('projects.equipment.store');
Route::put('equipment/{equipment}', [EquipmentController::class, 'update'])->name('equipment.update');
Route::delete('equipment/{equipment}', [EquipmentController::class, 'destroy'])->name('equipment.destroy');
Route::post('equipment/{equipment}/advance', [EquipmentController::class, 'advance'])->name('equipment.advance');
Route::post('equipment/{equipment}/preserve', [EquipmentController::class, 'preserve'])->name('equipment.preserve');
Route::get('equipment/{equipment}/details', [EquipmentController::class, 'details'])->name('equipment.details');
Route::post('equipment/{equipment}/documents', [EquipmentController::class, 'uploadDocument'])->name('equipment.documents.store');
Route::get('equipment/{equipment}/documents/{attachment}', [EquipmentController::class, 'downloadDocument'])->name('equipment.documents.show');

// Phase 4b — pipe spools, cables, installation checklist, quantity-fed progress.
Route::post('equipment/{equipment}/checklist', [EquipmentController::class, 'checklist'])->name('equipment.checklist');
Route::get('projects/{project}/spools', [PipeSpoolController::class, 'index'])->name('projects.spools.index');
Route::get('projects/{project}/spools/rows', [PipeSpoolController::class, 'rows'])->name('projects.spools.rows');
Route::post('projects/{project}/spools', [PipeSpoolController::class, 'store'])->name('projects.spools.store');
Route::put('spools/{spool}', [PipeSpoolController::class, 'update'])->name('spools.update');
Route::delete('spools/{spool}', [PipeSpoolController::class, 'destroy'])->name('spools.destroy');
Route::post('spools/{spool}/advance', [PipeSpoolController::class, 'advance'])->name('spools.advance');
Route::get('spool-station', [SpoolStationController::class, 'index'])->name('spool-station');
Route::get('spool-station/spool', [SpoolStationController::class, 'spool'])->name('spool-station.spool');
Route::post('spool-station/{spool}/install', [SpoolStationController::class, 'install'])->name('spool-station.install');
Route::get('projects/{project}/cables', [CableController::class, 'index'])->name('projects.cables.index');
Route::get('projects/{project}/cables/rows', [CableController::class, 'rows'])->name('projects.cables.rows');
Route::get('projects/{project}/cables/pulling', [CableController::class, 'pulling'])->name('projects.cables.pulling');
Route::post('projects/{project}/cables', [CableController::class, 'store'])->name('projects.cables.store');
Route::put('cables/{cable}', [CableController::class, 'update'])->name('cables.update');
Route::delete('cables/{cable}', [CableController::class, 'destroy'])->name('cables.destroy');
Route::post('cables/{cable}/step', [CableController::class, 'step'])->name('cables.step');
Route::get('projects/{project}/outfitting', [OutfittingProgressController::class, 'index'])->name('projects.outfitting');

// Phase 5a — test procedures, system tests, punch list.
Route::get('test-procedures', [TestProcedureController::class, 'index'])->name('test-procedures.index');
Route::post('test-procedures', [TestProcedureController::class, 'store'])->name('test-procedures.store');
Route::get('test-procedures/{test_procedure}', [TestProcedureController::class, 'show'])->name('test-procedures.show');
Route::put('test-procedures/{test_procedure}', [TestProcedureController::class, 'update'])->name('test-procedures.update');
Route::delete('test-procedures/{test_procedure}', [TestProcedureController::class, 'destroy'])->name('test-procedures.destroy');
Route::post('test-procedures/{test_procedure}/revise', [TestProcedureController::class, 'revise'])->name('test-procedures.revise');
Route::post('test-procedures/{test_procedure}/items', [TestProcedureController::class, 'storeItem'])->name('test-procedures.items.store');
Route::put('test-procedure-items/{test_procedure_item}', [TestProcedureController::class, 'updateItem'])->name('test-procedure-items.update');
Route::delete('test-procedure-items/{test_procedure_item}', [TestProcedureController::class, 'destroyItem'])->name('test-procedure-items.destroy');
Route::get('projects/{project}/tests', [SystemTestController::class, 'index'])->name('projects.tests.index');
Route::post('projects/{project}/tests', [SystemTestController::class, 'store'])->name('projects.tests.store');
Route::get('tests/{system_test}', [SystemTestController::class, 'show'])->name('tests.show');
Route::delete('tests/{system_test}', [SystemTestController::class, 'destroy'])->name('tests.destroy');
Route::post('tests/{system_test}/step', [SystemTestController::class, 'step'])->name('tests.step');
Route::post('test-results/{test_result}', [SystemTestController::class, 'record'])->name('test-results.record');
Route::get('projects/{project}/punch', [PunchController::class, 'index'])->name('projects.punch.index');
Route::get('projects/{project}/punch/rows', [PunchController::class, 'rows'])->name('projects.punch.rows');
Route::post('projects/{project}/punch', [PunchController::class, 'store'])->name('projects.punch.store');
Route::put('punch-items/{punch_item}', [PunchController::class, 'update'])->name('punch-items.update');
Route::delete('punch-items/{punch_item}', [PunchController::class, 'destroy'])->name('punch-items.destroy');
Route::post('punch-items/{punch_item}/step', [PunchController::class, 'step'])->name('punch-items.step');
Route::get('punch-items/{punch_item}/photos', [PunchController::class, 'photos'])->name('punch-items.photos');
Route::post('punch-items/{punch_item}/photos', [PunchController::class, 'uploadPhoto'])->name('punch-items.photos.store');
Route::get('punch-items/{punch_item}/photos/{attachment}', [PunchController::class, 'downloadPhoto'])->name('punch-items.photos.show');

// Phase 5b — system completion, trials, delivery dossier.
Route::get('projects/{project}/commissioning', [CommissioningBoardController::class, 'index'])->name('projects.commissioning');
Route::post('systems/{system}/completions', [CommissioningBoardController::class, 'sign'])->name('systems.completions.sign');
Route::post('system-completions/{system_completion}/owner', [CommissioningBoardController::class, 'ownerSign'])->name('system-completions.owner');
Route::delete('system-completions/{system_completion}', [CommissioningBoardController::class, 'withdraw'])->name('system-completions.withdraw');
Route::get('projects/{project}/trials', [TrialController::class, 'index'])->name('projects.trials.index');
Route::post('projects/{project}/trials', [TrialController::class, 'store'])->name('projects.trials.store');
Route::put('trial-campaigns/{trial_campaign}', [TrialController::class, 'update'])->name('trial-campaigns.update');
Route::delete('trial-campaigns/{trial_campaign}', [TrialController::class, 'destroy'])->name('trial-campaigns.destroy');
Route::post('trial-campaigns/{trial_campaign}/tests', [TrialController::class, 'storeTest'])->name('trial-campaigns.tests.store');
Route::get('projects/{project}/dossier', [DossierController::class, 'index'])->name('projects.dossier');
Route::get('projects/{project}/dossier/download', [DossierController::class, 'download'])->name('projects.dossier.download');
