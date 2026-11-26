<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 3b (docs/shipbuilding §5.2): the weld map and the weld records.
 *
 * A joint belongs to the lowest hull unit it is welded in; its material group
 * and thickness may be entered, or are taken from the parts it joins (the
 * steel grade's ISO/TR 15608 group, the thinner part). `spool_id` is added in
 * Phase 4 with the pipe spools.
 *
 * A weld record is who welded (a segment of) a joint, to which WPS, with
 * which consumable lot — accepted only when the WPS and the welder's
 * qualification cover the joint (WeldRecordService).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sb_weld_joints', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('sb_projects')->cascadeOnDelete();
            $table->foreignId('hull_unit_id')->constrained('sb_hull_units')->cascadeOnDelete();
            $table->string('joint_no', 80);
            $table->string('drawing_no', 80)->nullable();
            $table->string('drawing_revision', 20)->nullable();
            $table->string('joint_type', 2); // BW | FW
            $table->foreignId('part_a_id')->nullable()->constrained('sb_parts')->nullOnDelete();
            $table->foreignId('part_b_id')->nullable()->constrained('sb_parts')->nullOnDelete();
            $table->string('material_group', 10)->nullable();
            $table->decimal('thickness_mm', 8, 2)->nullable();
            $table->decimal('length_mm', 10, 1)->nullable();
            $table->string('position', 10)->nullable(); // ISO 6947
            $table->foreignId('wps_id')->nullable()->constrained('sb_wps')->nullOnDelete();
            $table->json('ndt_requirements')->nullable(); // [{"method":"UT","extent_pct":10}, …]
            $table->string('status', 20)->default('planned'); // planned | fitted | welded | vt_accepted | ndt_pending | accepted | repair
            $table->unsignedSmallInteger('repair_count')->default(0);
            $table->dateTime('fitted_at')->nullable();
            $table->dateTime('accepted_at')->nullable();
            $table->foreignId('tenant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->foreignId('deleted_by_id')->nullable()->constrained('users')->nullOnDelete();

            $table->index(['project_id', 'hull_unit_id']);
            $table->index(['project_id', 'status']);
        });

        Schema::create('sb_weld_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('weld_joint_id')->constrained('sb_weld_joints')->cascadeOnDelete();
            $table->foreignId('worker_id')->constrained('workers');
            $table->foreignId('worker_qualification_id')->nullable()->constrained('sb_worker_qualifications')->nullOnDelete();
            $table->foreignId('wps_id')->constrained('sb_wps');
            $table->foreignId('consumable_lot_id')->nullable()->constrained('material_lots')->nullOnDelete();
            $table->foreignId('work_order_id')->nullable()->constrained('work_orders')->nullOnDelete();
            $table->dateTime('welded_at');
            $table->decimal('length_mm', 10, 1)->nullable();
            $table->smallInteger('preheat_measured_c')->nullable();
            $table->boolean('is_repair')->default(false);
            $table->foreignId('recorded_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('tenant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->foreignId('deleted_by_id')->nullable()->constrained('users')->nullOnDelete();

            $table->index(['worker_id', 'welded_at']);
        });

        DB::statement('CREATE UNIQUE INDEX sb_weld_joints_joint_no_unique ON sb_weld_joints (project_id, joint_no) WHERE deleted_at IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('sb_weld_records');
        Schema::dropIfExists('sb_weld_joints');
    }
};
