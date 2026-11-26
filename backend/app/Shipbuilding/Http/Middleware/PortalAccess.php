<?php

namespace App\Shipbuilding\Http\Middleware;

use App\Shipbuilding\Models\ProjectMember;
use App\Shipbuilding\ShipbuildingServiceProvider;
use App\Support\ModuleRegistry;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The shipbuilding portal is for class surveyors and owner representatives
 * (decision 9): their role, the module on, and — on a project page —
 * membership of that project. Nothing else of the admin is reachable for them.
 */
class PortalAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(ModuleRegistry::isModuleEnabled(ShipbuildingServiceProvider::TAB), 404);
        $user = $request->user();
        abort_unless($user && $user->hasAnyRole(array_values(ProjectMember::ROLES)), 403);

        $project = $request->route('project');
        if ($project !== null) {
            $projectId = is_object($project) ? $project->id : (int) $project;
            abort_unless(ProjectMember::where('project_id', $projectId)->where('user_id', $user->id)->exists(), 403);
        }

        return $next($request);
    }
}
