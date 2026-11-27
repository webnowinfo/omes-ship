<?php

namespace App\Shipbuilding\Http\Controllers;

use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Shipbuilding landing page: the entry point to every shipyard page.
 *
 * Sections are listed here rather than in the page so the server decides what
 * exists — later phases add their entries without touching the frontend.
 */
class ShipbuildingHomeController extends Controller
{
    /**
     * Each section: [title, description, items: [label, href, icon]].
     *
     * @return array<int, array{title: string, description: string, items: array<int, array{label: string, href: string, icon: string}>}>
     */
    public static function sections(): array
    {
        return [
            [
                'title' => 'Projects',
                'description' => 'Newbuild, repair and conversion contracts, the vessels they are for, and their milestones.',
                'items' => [
                    ['label' => 'Projects', 'href' => '/admin/shipbuilding/projects', 'icon' => 'folder-kanban'],
                    ['label' => 'Vessels', 'href' => '/admin/shipbuilding/vessels', 'icon' => 'ship'],
                    ['label' => 'Vessel types', 'href' => '/admin/shipbuilding/vessel-types', 'icon' => 'list'],
                    ['label' => 'Hull breakdown levels', 'href' => '/admin/shipbuilding/unit-levels', 'icon' => 'layers'],
                ],
            ],
            [
                'title' => 'Steel',
                'description' => 'Steel grades and the heat number and mill certificate of every plate and profile received.',
                'items' => [
                    ['label' => 'Steel lots', 'href' => '/admin/shipbuilding/steel-lots', 'icon' => 'flame'],
                    ['label' => 'Steel grades', 'href' => '/admin/shipbuilding/steel-grades', 'icon' => 'layers-2'],
                    ['label' => 'Steel traceability', 'href' => '/admin/shipbuilding/traceability', 'icon' => 'route'],
                ],
            ],
            [
                'title' => 'Fabrication',
                'description' => 'Cutting nests from plates and remnants, the offcuts left over, and the plates and profiles waiting to be formed. Nests are planned per project.',
                'items' => [
                    ['label' => 'Cutting station', 'href' => '/admin/shipbuilding/cutting-station', 'icon' => 'scissors'],
                    ['label' => 'Remnants', 'href' => '/admin/shipbuilding/remnants', 'icon' => 'square-dashed'],
                    ['label' => 'Forming', 'href' => '/admin/shipbuilding/forming', 'icon' => 'spline'],
                ],
            ],
            [
                'title' => 'Welding and quality',
                'description' => 'Welding procedures, welders and the weld station, and the inspection and test plans. Weld map, NDT and inspections are per project.',
                'items' => [
                    ['label' => 'Weld station', 'href' => '/admin/shipbuilding/weld-station', 'icon' => 'flame'],
                    ['label' => 'Welders', 'href' => '/admin/shipbuilding/welders', 'icon' => 'flame-kindling'],
                    ['label' => 'WPS register', 'href' => '/admin/shipbuilding/wps', 'icon' => 'file-cog'],
                    ['label' => 'PQR register', 'href' => '/admin/shipbuilding/pqrs', 'icon' => 'file-check'],
                    ['label' => 'Inspection and test plans', 'href' => '/admin/shipbuilding/itp-templates', 'icon' => 'clipboard-check'],
                ],
            ],
            [
                'title' => 'Outfitting and commissioning',
                'description' => 'The spool station and the commissioning test procedures. Zones, systems, equipment, spools, cables, tests and the punch list are per project.',
                'items' => [
                    ['label' => 'Spool station', 'href' => '/admin/shipbuilding/spool-station', 'icon' => 'pipette'],
                    ['label' => 'Test procedures', 'href' => '/admin/shipbuilding/test-procedures', 'icon' => 'list-checks'],
                ],
            ],
            [
                'title' => 'Facilities',
                'description' => 'Docks, berths, quays, assembly areas and cranes, and who has them booked when.',
                'items' => [
                    ['label' => 'Facility planner', 'href' => '/admin/shipbuilding/facility-planner', 'icon' => 'calendar-range'],
                    ['label' => 'Facilities', 'href' => '/admin/shipbuilding/facilities', 'icon' => 'warehouse'],
                ],
            ],
            [
                'title' => 'Workforce',
                'description' => 'Trades, subcontractor personnel and the qualifications each worker holds.',
                'items' => [
                    ['label' => 'Workforce', 'href' => '/admin/shipbuilding/workforce', 'icon' => 'hard-hat'],
                    ['label' => 'Trade loading', 'href' => '/admin/shipbuilding/resource-loading', 'icon' => 'chart-column-stacked'],
                    ['label' => 'Qualifications', 'href' => '/admin/shipbuilding/qualifications', 'icon' => 'badge-check'],
                    ['label' => 'Trades', 'href' => '/admin/shipbuilding/trades', 'icon' => 'wrench'],
                    ['label' => 'Qualification types', 'href' => '/admin/shipbuilding/qualification-types', 'icon' => 'list-checks'],
                ],
            ],
        ];
    }

    public function index(): Response
    {
        return Inertia::render('shipbuilding/Index', [
            'sections' => self::sections(),
        ]);
    }
}
