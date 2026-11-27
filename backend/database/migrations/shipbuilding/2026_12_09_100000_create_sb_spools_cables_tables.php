<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 4b (docs/shipbuilding §6.1–6.3): pipe spools and cables, the
 * quantity feeds of installation work packages, and the equipment
 * installation checklist.
 *
 *  - Spools run planned → … → system tested; their welds are weld joints
 *    (`sb_weld_joints.spool_id`), and "NDT accepted" needs every one accepted.
 *  - Cables run planned → pulled → terminated (one end, then both) →
 *    insulation tested → connected; each end's termination is timed.
 *  - A work package may take its progress from a quantity source (spools
 *    installed, cable metres pulled, cable ends terminated, equipment
 *    installed), scoped to a zone and/or system.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sb_pipe_spools', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('sb_projects')->cascadeOnDelete();
            $table->string('spool_no', 80);
            $table->foreignId('system_id')->nullable()->constrained('sb_systems')->nullOnDelete();
            $table->foreignId('zone_id')->nullable()->constrained('sb_zones')->nullOnDelete();
            $table->foreignId('hull_unit_id')->nullable()->constrained('sb_hull_units')->nullOnDelete();
            $table->string('iso_drawing_no', 80)->nullable();
            $table->string('iso_revision', 20)->nullable();
            $table->string('line_class', 30)->nullable();
            $table->foreignId('material_id')->nullable()->constrained('materials')->nullOnDelete();
            $table->string('nominal_diameter', 20);
            $table->decimal('length_m', 8, 2)->nullable();
            $table->decimal('weight_kg', 10, 1)->nullable();
            $table->decimal('test_pressure_bar', 8, 2)->nullable();
            $table->string('coating_spec', 80)->nullable();
            $table->string('status', 20)->default('planned'); // planned | fabricated | welded | ndt_accepted | pressure_tested | coated | delivered | installed | system_tested
            $table->string('location', 100)->nullable();
            $table->dateTime('pressure_tested_at')->nullable();
            $table->dateTime('installed_at')->nullable();
            $table->foreignId('installed_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('tenant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->foreignId('deleted_by_id')->nullable()->constrained('users')->nullOnDelete();

            $table->index(['project_id', 'status']);
        });

        Schema::table('sb_weld_joints', function (Blueprint $table) {
            $table->foreignId('spool_id')->nullable()->after('hull_unit_id')->constrained('sb_pipe_spools')->nullOnDelete();
        });

        Schema::create('sb_cables', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('sb_projects')->cascadeOnDelete();
            $table->string('cable_no', 80);
            $table->string('cable_type', 50);
            $table->foreignId('material_id')->nullable()->constrained('materials')->nullOnDelete();
            $table->foreignId('system_id')->nullable()->constrained('sb_systems')->nullOnDelete();
            $table->foreignId('from_equipment_id')->nullable()->constrained('sb_equipment')->nullOnDelete();
            $table->foreignId('to_equipment_id')->nullable()->constrained('sb_equipment')->nullOnDelete();
            $table->string('from_location', 100)->nullable();
            $table->string('to_location', 100)->nullable();
            $table->decimal('design_length_m', 8, 1);
            $table->decimal('pulled_length_m', 8, 1)->nullable();
            $table->json('route')->nullable(); // ordered zone codes
            $table->string('status', 20)->default('planned'); // planned | pulled | terminated_from | terminated_to | insulation_tested | connected
            $table->decimal('insulation_resistance_mohm', 10, 2)->nullable();
            $table->dateTime('pulled_at')->nullable();
            $table->dateTime('from_terminated_at')->nullable();
            $table->dateTime('to_terminated_at')->nullable();
            $table->dateTime('tested_at')->nullable();
            $table->dateTime('connected_at')->nullable();
            $table->foreignId('tenant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->foreignId('deleted_by_id')->nullable()->constrained('users')->nullOnDelete();

            $table->index(['project_id', 'status']);
        });

        Schema::table('sb_work_packages', function (Blueprint $table) {
            $table->string('quantity_source', 30)->nullable(); // spools_installed | cable_metres_pulled | cable_ends_terminated | equipment_installed
            $table->boolean('quantity_auto_planned')->default(false); // planned quantity follows the whole scope
            $table->foreignId('zone_id')->nullable()->constrained('sb_zones')->nullOnDelete();
            $table->foreignId('system_id')->nullable()->constrained('sb_systems')->nullOnDelete();
        });

        Schema::table('sb_equipment', function (Blueprint $table) {
            $table->json('install_checklist')->nullable(); // foundation, alignment, connection — each {done_at, by, note}
        });

        DB::statement('CREATE UNIQUE INDEX sb_pipe_spools_no_unique ON sb_pipe_spools (project_id, spool_no) WHERE deleted_at IS NULL');
        DB::statement('CREATE UNIQUE INDEX sb_cables_no_unique ON sb_cables (project_id, cable_no) WHERE deleted_at IS NULL');
    }

    public function down(): void
    {
        Schema::table('sb_equipment', function (Blueprint $table) {
            $table->dropColumn('install_checklist');
        });
        Schema::table('sb_work_packages', function (Blueprint $table) {
            $table->dropConstrainedForeignId('system_id');
            $table->dropConstrainedForeignId('zone_id');
            $table->dropColumn(['quantity_source', 'quantity_auto_planned']);
        });
        Schema::dropIfExists('sb_cables');
        Schema::table('sb_weld_joints', function (Blueprint $table) {
            $table->dropConstrainedForeignId('spool_id');
        });
        Schema::dropIfExists('sb_pipe_spools');
    }
};
