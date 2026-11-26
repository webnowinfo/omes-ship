<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 3d (docs/shipbuilding §5.2): inspection and test plans, inspection
 * requests to class and owner, hold points, and the external parties.
 *
 * Each ITP item says per party — yard QC, owner, class — whether it is a hold
 * (H), witness (W), document review (R) or surveillance (S) point. An item
 * may name the routing step it applies to (`step_name`): when a work package
 * starts that step and someone holds it, a HOLD_POINT issue blocks the
 * package until every hold party has accepted the inspection.
 *
 * Class surveyors and owner representatives log in with their own roles and
 * see only the projects they are members of (decision 9).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sb_itp_templates', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50);
            $table->string('name');
            $table->string('stage', 30);
            $table->string('discipline', 30);
            $table->boolean('is_active')->default(true);
            $table->foreignId('tenant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->foreignId('deleted_by_id')->nullable()->constrained('users')->nullOnDelete();
        });

        Schema::create('sb_itp_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('itp_template_id')->constrained('sb_itp_templates')->cascadeOnDelete();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->string('activity');
            $table->string('reference')->nullable();
            $table->string('acceptance_criteria')->nullable();
            $table->string('yard_qc', 1)->nullable(); // H | W | R | S
            $table->string('owner', 1)->nullable();
            $table->string('class', 1)->nullable();
            $table->unsignedSmallInteger('notice_hours')->default(24);
            $table->string('step_name')->nullable(); // routing step that triggers the hold point
            $table->foreignId('tenant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->foreignId('deleted_by_id')->nullable()->constrained('users')->nullOnDelete();
        });

        Schema::create('sb_inspection_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('sb_projects')->cascadeOnDelete();
            $table->string('request_no', 50);
            $table->foreignId('itp_item_id')->constrained('sb_itp_items');
            $table->foreignId('work_package_id')->nullable()->constrained('sb_work_packages')->nullOnDelete();
            $table->foreignId('hull_unit_id')->nullable()->constrained('sb_hull_units')->nullOnDelete();
            $table->unsignedBigInteger('system_id')->nullable()->index(); // sb_systems, Phase 4
            $table->foreignId('weld_joint_id')->nullable()->constrained('sb_weld_joints')->nullOnDelete();
            $table->string('location')->nullable();
            $table->dateTime('requested_for');
            $table->string('status', 20)->default('requested'); // requested | confirmed | postponed | inspected | cancelled
            $table->foreignId('hold_issue_id')->nullable()->constrained('issues')->nullOnDelete();
            $table->foreignId('requested_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->foreignId('tenant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->foreignId('deleted_by_id')->nullable()->constrained('users')->nullOnDelete();

            $table->index(['project_id', 'requested_for']);
        });

        // One row per party called to the inspection; its result is that party's signature.
        Schema::create('sb_inspection_request_parties', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inspection_request_id')->constrained('sb_inspection_requests')->cascadeOnDelete();
            $table->string('party', 10); // yard_qc | owner | class
            $table->string('involvement', 1); // H | W | R
            $table->string('result', 30)->nullable(); // accepted | accepted_with_comments | rejected | waived
            $table->text('comments')->nullable();
            $table->foreignId('signed_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('signed_at')->nullable();
            $table->boolean('signed_on_behalf')->default(false);
            $table->foreignId('tenant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['inspection_request_id', 'party']);
        });

        Schema::create('sb_project_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('sb_projects')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('party', 10); // owner | class
            $table->foreignId('tenant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->foreignId('deleted_by_id')->nullable()->constrained('users')->nullOnDelete();
        });

        DB::statement('CREATE UNIQUE INDEX sb_itp_templates_code_unique ON sb_itp_templates (code, COALESCE(tenant_id, 0)) WHERE deleted_at IS NULL');
        DB::statement('CREATE UNIQUE INDEX sb_inspection_requests_no_unique ON sb_inspection_requests (project_id, request_no) WHERE deleted_at IS NULL');
        DB::statement('CREATE UNIQUE INDEX sb_project_members_unique ON sb_project_members (project_id, user_id) WHERE deleted_at IS NULL');

        // The external parties' roles: no permissions and no admin tabs — only the shipbuilding portal.
        foreach (['Surveyor', 'Owner representative'] as $role) {
            \Spatie\Permission\Models\Role::findOrCreate($role, 'web');
        }
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('sb_project_members');
        Schema::dropIfExists('sb_inspection_request_parties');
        Schema::dropIfExists('sb_inspection_requests');
        Schema::dropIfExists('sb_itp_items');
        Schema::dropIfExists('sb_itp_templates');
    }
};
