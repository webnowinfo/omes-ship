<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 2B-c (docs/shipbuilding §4.2): nests (cutting plans), the parts each
 * nest places, and the remnants a cut leaves.
 *
 * A nest is cut from either a full plate (`material_lot_id`) or a remnant
 * (`source_remnant_id`, whose lot is then copied to `material_lot_id`), so the
 * plate's heat number reaches every part either way. Remnants are yard stock,
 * not project stock: an offcut of one hull can be nested for the next.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sb_nests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('sb_projects')->cascadeOnDelete();
            $table->string('nest_no', 50);
            $table->foreignId('material_id')->constrained('materials');
            $table->foreignId('material_lot_id')->nullable()->constrained('material_lots')->nullOnDelete();
            $table->foreignId('workstation_id')->nullable()->constrained('workstations')->nullOnDelete();
            $table->decimal('plate_length_mm', 10, 1);
            $table->decimal('plate_width_mm', 10, 1);
            $table->decimal('utilisation_pct', 5, 2)->nullable();
            $table->string('program_ref', 100)->nullable();
            $table->string('status', 20)->default('planned'); // planned | released | cut | cancelled
            $table->dateTime('released_at')->nullable();
            $table->dateTime('cut_at')->nullable();
            $table->foreignId('cut_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('tenant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->foreignId('deleted_by_id')->nullable()->constrained('users')->nullOnDelete();

            $table->index(['project_id', 'status']);
        });

        Schema::create('sb_nest_parts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('nest_id')->constrained('sb_nests')->cascadeOnDelete();
            $table->foreignId('part_id')->constrained('sb_parts')->cascadeOnDelete();
            $table->unsignedInteger('quantity')->default(1);
            $table->foreignId('tenant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->foreignId('deleted_by_id')->nullable()->constrained('users')->nullOnDelete();

            $table->index('part_id');
        });

        Schema::create('sb_remnants', function (Blueprint $table) {
            $table->id();
            $table->string('remnant_no', 60);
            $table->foreignId('nest_id')->nullable()->constrained('sb_nests')->nullOnDelete();
            $table->foreignId('material_lot_id')->constrained('material_lots');
            $table->decimal('length_mm', 10, 1);
            $table->decimal('width_mm', 10, 1);
            $table->decimal('area_m2', 8, 3);
            $table->foreignId('warehouse_id')->nullable()->constrained('warehouses')->nullOnDelete();
            $table->string('status', 20)->default('available'); // available | used | scrapped
            $table->foreignId('used_in_nest_id')->nullable()->constrained('sb_nests')->nullOnDelete();
            $table->foreignId('tenant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->foreignId('deleted_by_id')->nullable()->constrained('users')->nullOnDelete();

            $table->index(['status', 'material_lot_id']);
        });

        Schema::table('sb_nests', function (Blueprint $table) {
            $table->foreignId('source_remnant_id')->nullable()->after('material_lot_id')->constrained('sb_remnants')->nullOnDelete();
        });

        DB::statement('CREATE UNIQUE INDEX sb_nests_nest_no_unique ON sb_nests (project_id, nest_no) WHERE deleted_at IS NULL');
        DB::statement('CREATE UNIQUE INDEX sb_nest_parts_part_unique ON sb_nest_parts (nest_id, part_id) WHERE deleted_at IS NULL');
        DB::statement('CREATE UNIQUE INDEX sb_remnants_remnant_no_unique ON sb_remnants (remnant_no, COALESCE(tenant_id, 0)) WHERE deleted_at IS NULL');
    }

    public function down(): void
    {
        Schema::table('sb_nests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('source_remnant_id');
        });
        Schema::dropIfExists('sb_remnants');
        Schema::dropIfExists('sb_nest_parts');
        Schema::dropIfExists('sb_nests');
    }
};
