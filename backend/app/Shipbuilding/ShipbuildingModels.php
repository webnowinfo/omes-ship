<?php

namespace App\Shipbuilding;

/**
 * The shipbuilding models that soft-delete, keyed by table — merged into
 * `SoftDeleteRegistry` through the `softdeletes.models` filter.
 *
 * Every new deletable shipbuilding model is added here (CLAUDE.md hard rule 9).
 */
final class ShipbuildingModels
{
    /** @var array<string, class-string> */
    public const SOFT_DELETES = [
        'sb_trades' => Models\Trade::class,
        'sb_qualification_types' => Models\QualificationType::class,
        'sb_worker_qualifications' => Models\WorkerQualification::class,
        'sb_vessel_types' => Models\VesselType::class,
        'sb_vessels' => Models\Vessel::class,
        'sb_projects' => Models\Project::class,
        'sb_milestones' => Models\Milestone::class,
        'sb_work_packages' => Models\WorkPackage::class,
        'sb_wp_dependencies' => Models\WpDependency::class,
        'sb_facilities' => Models\Facility::class,
        'sb_facility_reservations' => Models\FacilityReservation::class,
        'sb_work_package_trade_hours' => Models\WorkPackageTradeHours::class,
        'sb_unit_levels' => Models\UnitLevel::class,
        'sb_hull_units' => Models\HullUnit::class,
        'sb_parts' => Models\Part::class,
        'sb_steel_specs' => Models\SteelSpec::class,
        'sb_nests' => Models\Nest::class,
        'sb_nest_parts' => Models\NestPart::class,
        'sb_remnants' => Models\Remnant::class,
        'sb_drawings' => Models\Drawing::class,
        'sb_pqrs' => Models\Pqr::class,
        'sb_wps' => Models\Wps::class,
        'sb_weld_joints' => Models\WeldJoint::class,
        'sb_weld_records' => Models\WeldRecord::class,
        'sb_ndt_requests' => Models\NdtRequest::class,
        'sb_ndt_request_joints' => Models\NdtRequestJoint::class,
        'sb_dimensional_checks' => Models\DimensionalCheck::class,
        'sb_dimensional_points' => Models\DimensionalPoint::class,
        'sb_itp_templates' => Models\ItpTemplate::class,
        'sb_itp_items' => Models\ItpItem::class,
        'sb_inspection_requests' => Models\InspectionRequest::class,
        'sb_project_members' => Models\ProjectMember::class,
        'sb_zones' => Models\Zone::class,
        'sb_systems' => Models\ShipSystem::class,
        'sb_equipment' => Models\Equipment::class,
        'sb_pipe_spools' => Models\PipeSpool::class,
        'sb_cables' => Models\Cable::class,
        'sb_test_procedures' => Models\TestProcedure::class,
        'sb_test_procedure_items' => Models\TestProcedureItem::class,
        'sb_tests' => Models\SystemTest::class,
        'sb_punch_items' => Models\PunchItem::class,
        'sb_system_completions' => Models\SystemCompletion::class,
        'sb_trial_campaigns' => Models\TrialCampaign::class,
    ];
}
