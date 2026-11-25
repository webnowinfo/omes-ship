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
        return [];
    }

    public function index(): Response
    {
        return Inertia::render('shipbuilding/Index', [
            'sections' => self::sections(),
        ]);
    }
}
