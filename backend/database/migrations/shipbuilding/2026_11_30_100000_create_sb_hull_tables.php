<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 2B-a (docs/shipbuilding §4.2): the hull breakdown and its parts.
 *
 * Unit levels are the yard's own vocabulary (hull, ring section, block, panel,
 * …) and are not enforced on the tree, so a tug can go straight from hull to
 * panels. Hull units carry a materialised path (`/1/5/22/`) so a subtree is a
 * single LIKE and moving a unit rewrites only that subtree.
 *
 * Steel traceability on parts (`material_lot_id`, `cut_at`) is filled by
 * nesting in Phase 2B-c; `revision_flag_at` by drawing change impact in 2B-d.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sb_unit_levels', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50);
            $table->string('name');
            $table->unsignedSmallInteger('depth')->default(0);
            $table->boolean('is_erection_unit')->default(false);
            $table->foreignId('tenant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->foreignId('deleted_by_id')->nullable()->constrained('users')->nullOnDelete();
        });

        Schema::create('sb_hull_units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('sb_projects')->cascadeOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('sb_hull_units')->cascadeOnDelete();
            $table->foreignId('level_id')->constrained('sb_unit_levels');
            $table->string('code', 50);
            $table->string('name')->nullable();
            $table->string('path', 500)->default('/');
            $table->string('frame_from', 20)->nullable();
            $table->string('frame_to', 20)->nullable();
            $table->string('deck', 50)->nullable();
            $table->string('side', 1)->nullable(); // P | S | C
            $table->decimal('net_weight_t', 10, 3)->nullable();
            $table->decimal('gross_weight_t', 10, 3)->nullable();
            $table->decimal('cog_x_m', 8, 3)->nullable();
            $table->decimal('cog_y_m', 8, 3)->nullable();
            $table->decimal('cog_z_m', 8, 3)->nullable();
            $table->string('status', 20)->default('planned'); // planned | in_fabrication | assembled | outfitted | painted | erected
            $table->dateTime('erected_at')->nullable();
            $table->foreignId('tenant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->foreignId('deleted_by_id')->nullable()->constrained('users')->nullOnDelete();

            $table->index(['project_id', 'parent_id']);
            $table->index('path');
        });

        Schema::create('sb_parts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('sb_projects')->cascadeOnDelete();
            $table->foreignId('hull_unit_id')->constrained('sb_hull_units')->cascadeOnDelete();
            $table->string('part_no', 80);
            $table->string('drawing_no', 80)->nullable();
            $table->string('drawing_revision', 20)->nullable();
            $table->string('part_type', 20)->default('plate'); // plate | profile | bracket | pipe | other
            $table->foreignId('material_id')->nullable()->constrained('materials')->nullOnDelete();
            $table->decimal('thickness_mm', 8, 2)->nullable();
            $table->decimal('length_mm', 10, 1)->nullable();
            $table->decimal('width_mm', 10, 1)->nullable();
            $table->decimal('net_weight_kg', 10, 2)->nullable();
            $table->unsignedInteger('quantity')->default(1);
            $table->boolean('needs_forming')->default(false);
            $table->string('status', 20)->default('planned'); // planned | nested | cut | formed | fitted
            $table->foreignId('material_lot_id')->nullable()->constrained('material_lots')->nullOnDelete();
            $table->dateTime('cut_at')->nullable();
            $table->dateTime('revision_flag_at')->nullable();
            $table->foreignId('tenant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->foreignId('deleted_by_id')->nullable()->constrained('users')->nullOnDelete();

            $table->index(['project_id', 'hull_unit_id']);
            $table->index(['project_id', 'status']);
        });

        Schema::table('sb_work_packages', function (Blueprint $table) {
            $table->foreignId('hull_unit_id')->nullable()->after('project_id')->constrained('sb_hull_units')->nullOnDelete();
        });

        DB::statement('CREATE UNIQUE INDEX sb_unit_levels_code_unique ON sb_unit_levels (code, COALESCE(tenant_id, 0)) WHERE deleted_at IS NULL');
        DB::statement('CREATE UNIQUE INDEX sb_hull_units_code_unique ON sb_hull_units (project_id, code) WHERE deleted_at IS NULL');
        DB::statement('CREATE UNIQUE INDEX sb_parts_part_no_unique ON sb_parts (project_id, part_no) WHERE deleted_at IS NULL');
    }

    public function down(): void
    {
        Schema::table('sb_work_packages', function (Blueprint $table) {
            $table->dropConstrainedForeignId('hull_unit_id');
        });
        Schema::dropIfExists('sb_parts');
        Schema::dropIfExists('sb_hull_units');
        Schema::dropIfExists('sb_unit_levels');
    }
};
