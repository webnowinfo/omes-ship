<?php

namespace App\Shipbuilding;

use App\Extension\FilterRegistry;
use App\Support\ModuleRegistry;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Everything the shipyard adds to OpenMES, wired in from one place.
 *
 * The shipbuilding code lives in its own namespace, migrations folder and
 * routes file (see docs/shipbuilding/), and joins the core through the same
 * extension seams a module uses — so an upstream merge rarely touches it and
 * core files only carry the few lines that point here.
 */
class ShipbuildingServiceProvider extends ServiceProvider
{
    /** The admin tab that gates every shipbuilding page (Settings → Access). */
    public const TAB = 'shipbuilding';

    public function boot(): void
    {
        $this->loadMigrationsFrom(database_path('migrations/shipbuilding'));

        $filters = $this->app->make(FilterRegistry::class);

        // One tab for the whole area: TabAccessMiddleware maps every
        // /admin/shipbuilding path to it and checks `tab:shipbuilding`.
        $filters->addFilter('tabs.registry', fn (array $tabs) => $tabs + [
            self::TAB => ['label' => 'Shipbuilding', 'prefixes' => ['/admin/shipbuilding']],
        ]);

        // And one optional module with the same key, off by default: a plant that
        // does not build ships never sees the area. Settings → Modules switches
        // it on, and so does installing the Commercial shipyard example company.
        // While it is off the menu group is hidden and every route answers 404.
        $filters->addFilter('modules.optional', fn (array $modules) => $modules + [
            self::TAB => [
                'label' => 'Shipbuilding',
                'description' => 'Vessel projects, hull construction, steel traceability, welding and quality records, outfitting and commissioning.',
                'default' => false,
            ],
        ]);

        // Shipbuilding imports on Admin → Import — only while the module is on,
        // so a plant that never builds ships is not offered vessel imports.
        $filters->addFilter('import.entities', fn (array $entities) => ModuleRegistry::isModuleEnabled(self::TAB)
            ? [
                ...$entities,
                Importers\VesselImporter::class, Importers\ProjectImporter::class, Importers\MilestoneImporter::class,
                Importers\HullUnitImporter::class, Importers\PartImporter::class, Importers\SteelLotImporter::class,
                Importers\NestImporter::class, Importers\WeldJointImporter::class,
                Importers\ZoneImporter::class, Importers\ShipSystemImporter::class, Importers\EquipmentImporter::class,
                Importers\SpoolImporter::class, Importers\CableImporter::class,
            ]
            : $entities);

        // Deletable shipbuilding entities join the Trash page and the
        // soft-delete aware validation like any core model.
        $filters->addFilter('softdeletes.models', fn (array $models) => $models + ShipbuildingModels::SOFT_DELETES);

        // The operator's job card: when the order being worked on is a work
        // package, say which project and stage it belongs to and how its hours
        // stand. Plain card data — no frontend component needed.
        $this->app->make(\App\Extension\HookRegistry::class)->listen(
            'display.operator.work_order.sections',
            fn (array $context) => ModuleRegistry::isModuleEnabled(self::TAB)
                ? Services\JobCard::forWorkOrder((int) ($context['workOrderId'] ?? 0))
                : null,
        );

        // No certificate, no cutting: a steel lot is released only with its heat
        // number and the certificate its grade requires — enforced on the model
        // so it holds for every path that releases a lot.
        \App\Models\MaterialLot::saving(function (\App\Models\MaterialLot $lot) {
            if ($lot->status !== \App\Models\MaterialLot::STATUS_RELEASED
                || ($lot->exists && ! $lot->isDirty('status'))
                || ! ModuleRegistry::isModuleEnabled(self::TAB)) {
                return;
            }
            if ($problem = Services\SteelReleaseGuard::problem($lot)) {
                throw \Illuminate\Validation\ValidationException::withMessages(['status' => $problem]);
            }
        });

        // Hold points: a work package starting a routing step that an ITP item
        // holds calls the inspection and stops the package (Phase 3d). Never
        // allowed to break the step change itself.
        \App\Models\BatchStep::updated(function (\App\Models\BatchStep $step) {
            if (! $step->wasChanged('status') || $step->status !== \App\Models\BatchStep::STATUS_IN_PROGRESS || ! ModuleRegistry::isModuleEnabled(self::TAB)) {
                return;
            }
            try {
                app(Services\InspectionService::class)->reachStep($step);
            } catch (\Throwable $e) {
                report($e);
            }
        });

        // Installation packages measured by quantity follow the outfitting records
        // (Phase 4b); a weld joint leaving "accepted" takes its spool back to welded.
        // Never allowed to break the save itself.
        foreach ([Models\PipeSpool::class, Models\Cable::class, Models\Equipment::class] as $fed) {
            $refresh = function (\Illuminate\Database\Eloquent\Model $record) use ($fed) {
                if (! ModuleRegistry::isModuleEnabled(self::TAB)) {
                    return;
                }
                try {
                    app(Services\QuantityFeedService::class)->refreshProject((int) $record->project_id, $fed);
                } catch (\Throwable $e) {
                    report($e);
                }
            };
            $fed::saved($refresh);
            $fed::deleted($refresh);
        }
        Models\WeldJoint::saved(function (Models\WeldJoint $joint) {
            if (($joint->wasChanged('status') || $joint->wasRecentlyCreated || $joint->wasChanged('spool_id')) && ModuleRegistry::isModuleEnabled(self::TAB)) {
                app(Services\SpoolService::class)->jointChanged($joint);
            }
        });

        // Delivery (Phase 5b): the delivery milestone's actual date needs every system
        // handed over and no open A or B punch items (C only with the owner's
        // agreement) — on the model, so it holds for every path that sets it.
        Models\Milestone::saving(function (Models\Milestone $milestone) {
            if ($milestone->type !== 'delivery' || $milestone->actual_date === null || ! $milestone->isDirty('actual_date')
                || ! ModuleRegistry::isModuleEnabled(self::TAB)) {
                return;
            }
            $project = Models\Project::find($milestone->project_id);
            if ($project && ($problems = app(Services\DeliveryDossierService::class)->deliveryProblems($project))) {
                throw \Illuminate\Validation\ValidationException::withMessages(['actual_date' => __('Not ready for delivery: :problems', ['problems' => implode(' ', $problems)])]);
            }
        });

        // Class surveyors and owner representatives land in their portal, not the admin.
        $filters->addFilter('auth.landing_url', function ($url, array $context) {
            $user = $context['user'] ?? null;

            return $user && ! $user->hasRole('Admin') && $user->hasAnyRole(array_values(Models\ProjectMember::ROLES))
                && ModuleRegistry::isModuleEnabled(self::TAB)
                ? route('shipbuilding.portal.index')
                : null;
        });

        // Weekly earned-value snapshots for the S-curve (Monday morning, before
        // the planning meeting). Runs under the existing `schedule:run`.
        if ($this->app->runningInConsole()) {
            $this->commands([Console\SnapshotProgressCommand::class]);
        }
        $this->callAfterResolving(\Illuminate\Console\Scheduling\Schedule::class, function ($schedule) {
            $schedule->command('shipbuilding:snapshot-progress')->weeklyOn(1, '05:30')->withoutOverlapping();
        });

        if (! $this->app->routesAreCached()) {
            Route::middleware(['web', 'auth', 'tab.access'])
                ->prefix('admin/shipbuilding')
                ->as('admin.shipbuilding.')
                ->group(base_path('routes/shipbuilding.php'));

            // The external parties' portal: its own middleware, no admin tab.
            Route::middleware(['web', 'auth', Http\Middleware\PortalAccess::class])
                ->prefix('shipbuilding-portal')
                ->as('shipbuilding.portal.')
                ->group(base_path('routes/shipbuilding-portal.php'));
        }
    }
}
