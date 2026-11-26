<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 3c (docs/shipbuilding §5.2): NDT requests and results, dimensional
 * control, and the links that tie a non-conformance (core Issue) to the hull.
 *
 * NDT extent is the share of a joint's length examined (UT 10 % of a 6 m butt
 * is 600 mm), recorded per joint on the request. A rejected sampled joint
 * proposes an extension — further joints of the same welder and WPS — sized
 * per project by `sb_projects.ndt_extension_joints` (0 switches it off).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sb_projects', function (Blueprint $table) {
            $table->unsignedSmallInteger('ndt_extension_joints')->default(2);
        });

        Schema::create('sb_ndt_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('sb_projects')->cascadeOnDelete();
            $table->string('request_no', 50);
            $table->string('method', 10); // VT | MT | PT | UT | PAUT | RT
            $table->foreignId('ndt_company_id')->nullable()->constrained('companies')->nullOnDelete();
            $table->foreignId('extension_of_id')->nullable()->constrained('sb_ndt_requests')->nullOnDelete();
            $table->string('status', 20)->default('requested'); // requested | in_progress | reported
            $table->foreignId('requested_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('requested_at');
            $table->text('notes')->nullable();
            $table->foreignId('tenant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->foreignId('deleted_by_id')->nullable()->constrained('users')->nullOnDelete();
        });

        Schema::create('sb_ndt_request_joints', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ndt_request_id')->constrained('sb_ndt_requests')->cascadeOnDelete();
            $table->foreignId('weld_joint_id')->constrained('sb_weld_joints')->cascadeOnDelete();
            $table->decimal('extent_mm', 10, 1)->nullable(); // null: the full length
            $table->foreignId('tenant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->foreignId('deleted_by_id')->nullable()->constrained('users')->nullOnDelete();
        });

        // Results are the inspection record: never edited or deleted.
        Schema::create('sb_ndt_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ndt_request_id')->constrained('sb_ndt_requests')->cascadeOnDelete();
            $table->foreignId('weld_joint_id')->constrained('sb_weld_joints')->cascadeOnDelete();
            $table->string('method', 10);
            $table->foreignId('inspector_worker_id')->constrained('workers');
            $table->foreignId('inspector_qualification_id')->nullable()->constrained('sb_worker_qualifications')->nullOnDelete();
            $table->string('result', 10); // accepted | rejected
            $table->string('defect_code', 10)->nullable(); // ISO 6520-1
            $table->decimal('defect_position_mm', 10, 1)->nullable();
            $table->decimal('defect_length_mm', 10, 1)->nullable();
            $table->string('report_no', 50)->nullable();
            $table->foreignId('report_attachment_id')->nullable()->constrained('attachments')->nullOnDelete();
            $table->dateTime('examined_at');
            $table->foreignId('recorded_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('tenant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->index(['weld_joint_id', 'method']);
        });

        Schema::create('sb_dimensional_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('sb_projects')->cascadeOnDelete();
            $table->foreignId('hull_unit_id')->constrained('sb_hull_units')->cascadeOnDelete();
            $table->string('stage', 20); // panel | block | pre_erection | erected
            $table->dateTime('measured_at');
            $table->foreignId('measured_by_worker_id')->nullable()->constrained('workers')->nullOnDelete();
            $table->foreignId('tool_id')->nullable()->constrained('tools')->nullOnDelete();
            $table->string('result', 10)->nullable(); // accepted | rejected, set when completed
            $table->dateTime('completed_at')->nullable();
            $table->string('report_ref', 100)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('tenant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->foreignId('deleted_by_id')->nullable()->constrained('users')->nullOnDelete();
        });

        Schema::create('sb_dimensional_points', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dimensional_check_id')->constrained('sb_dimensional_checks')->cascadeOnDelete();
            $table->string('name', 80); // e.g. FR112-DK2-P
            $table->decimal('nominal_mm', 12, 2);
            $table->decimal('measured_mm', 12, 2);
            $table->decimal('tolerance_minus_mm', 8, 2);
            $table->decimal('tolerance_plus_mm', 8, 2);
            $table->decimal('deviation_mm', 10, 2);
            $table->boolean('is_within');
            $table->foreignId('tenant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->foreignId('deleted_by_id')->nullable()->constrained('users')->nullOnDelete();
        });

        // One row per non-conformance (core Issue) that concerns the hull, a joint or a system (Phase 4).
        Schema::create('sb_issue_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('issue_id')->unique()->constrained('issues')->cascadeOnDelete();
            $table->foreignId('project_id')->nullable()->constrained('sb_projects')->cascadeOnDelete();
            $table->foreignId('hull_unit_id')->nullable()->constrained('sb_hull_units')->nullOnDelete();
            $table->foreignId('weld_joint_id')->nullable()->constrained('sb_weld_joints')->nullOnDelete();
            $table->unsignedBigInteger('system_id')->nullable()->index(); // sb_systems, Phase 4
            $table->foreignId('tenant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->timestamps();
        });

        DB::statement('CREATE UNIQUE INDEX sb_ndt_requests_no_unique ON sb_ndt_requests (project_id, request_no) WHERE deleted_at IS NULL');
        DB::statement('CREATE UNIQUE INDEX sb_ndt_request_joints_unique ON sb_ndt_request_joints (ndt_request_id, weld_joint_id) WHERE deleted_at IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('sb_issue_links');
        Schema::dropIfExists('sb_dimensional_points');
        Schema::dropIfExists('sb_dimensional_checks');
        Schema::dropIfExists('sb_ndt_results');
        Schema::dropIfExists('sb_ndt_request_joints');
        Schema::dropIfExists('sb_ndt_requests');
        Schema::table('sb_projects', function (Blueprint $table) {
            $table->dropColumn('ndt_extension_joints');
        });
    }
};
