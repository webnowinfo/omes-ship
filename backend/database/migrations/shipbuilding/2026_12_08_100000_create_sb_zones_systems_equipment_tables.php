<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 4a (docs/shipbuilding §6.1): the spatial and functional breakdowns
 * for outfitting, and the tagged equipment.
 *
 *  - Zones (zone → compartment → room / tank / void), with the hull units
 *    each spans, so pre-outfitting in a block can be planned per zone.
 *  - Systems (SFI system → subsystem), ordered for commissioning.
 *  - Equipment, with its life from ordered to commissioned and its
 *    preservation while in store (a log of every preservation round).
 *
 * The `system_id` columns already on issue links and inspection requests
 * (Phase 3) refer to these systems; they stay plain indexed columns, as
 * adding a foreign key to an existing column is not portable.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sb_zones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('sb_projects')->cascadeOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('sb_zones')->cascadeOnDelete();
            $table->string('code', 50);
            $table->string('name')->nullable();
            $table->string('kind', 20)->default('zone'); // zone | compartment | room | tank | void
            $table->string('deck', 50)->nullable();
            $table->string('frame_from', 20)->nullable();
            $table->string('frame_to', 20)->nullable();
            $table->foreignId('tenant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->foreignId('deleted_by_id')->nullable()->constrained('users')->nullOnDelete();

            $table->index(['project_id', 'parent_id']);
        });

        Schema::create('sb_zone_hull_units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('zone_id')->constrained('sb_zones')->cascadeOnDelete();
            $table->foreignId('hull_unit_id')->constrained('sb_hull_units')->cascadeOnDelete();
            $table->unique(['zone_id', 'hull_unit_id']);
        });

        Schema::create('sb_systems', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('sb_projects')->cascadeOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('sb_systems')->cascadeOnDelete();
            $table->string('code', 50); // SFI, e.g. 721
            $table->string('name');
            $table->string('discipline', 30)->default('machinery');
            $table->unsignedInteger('commissioning_order')->nullable();
            $table->foreignId('tenant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->foreignId('deleted_by_id')->nullable()->constrained('users')->nullOnDelete();

            $table->index(['project_id', 'parent_id']);
        });

        Schema::create('sb_equipment', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('sb_projects')->cascadeOnDelete();
            $table->string('tag_no', 80);
            $table->string('name');
            $table->foreignId('system_id')->nullable()->constrained('sb_systems')->nullOnDelete();
            $table->foreignId('zone_id')->nullable()->constrained('sb_zones')->nullOnDelete();
            $table->foreignId('hull_unit_id')->nullable()->constrained('sb_hull_units')->nullOnDelete();
            $table->foreignId('material_id')->nullable()->constrained('materials')->nullOnDelete();
            $table->foreignId('supplier_company_id')->nullable()->constrained('companies')->nullOnDelete();
            $table->string('purchase_ref', 80)->nullable();
            $table->string('serial_no', 80)->nullable();
            $table->boolean('owner_supplied')->default(false);
            $table->decimal('weight_kg', 12, 1)->nullable();
            $table->string('status', 20)->default('ordered'); // ordered | received | in_store | issued | installed | aligned | connected | commissioned
            $table->dateTime('installed_at')->nullable();
            $table->unsignedSmallInteger('preservation_interval_days')->nullable();
            $table->date('last_preserved_at')->nullable();
            $table->string('preservation_task')->nullable(); // e.g. "Turn the shaft by hand, check the desiccant"
            $table->foreignId('tenant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->foreignId('deleted_by_id')->nullable()->constrained('users')->nullOnDelete();

            $table->index(['project_id', 'status']);
            $table->index(['project_id', 'system_id']);
        });

        Schema::create('sb_equipment_preservations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('equipment_id')->constrained('sb_equipment')->cascadeOnDelete();
            $table->date('preserved_on');
            $table->foreignId('preserved_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note')->nullable();
            $table->foreignId('tenant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->timestamps();
        });

        DB::statement('CREATE UNIQUE INDEX sb_zones_code_unique ON sb_zones (project_id, code) WHERE deleted_at IS NULL');
        DB::statement('CREATE UNIQUE INDEX sb_systems_code_unique ON sb_systems (project_id, code) WHERE deleted_at IS NULL');
        DB::statement('CREATE UNIQUE INDEX sb_equipment_tag_unique ON sb_equipment (project_id, tag_no) WHERE deleted_at IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('sb_equipment_preservations');
        Schema::dropIfExists('sb_equipment');
        Schema::dropIfExists('sb_systems');
        Schema::dropIfExists('sb_zone_hull_units');
        Schema::dropIfExists('sb_zones');
    }
};
